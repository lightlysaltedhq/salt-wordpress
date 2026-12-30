<?php
/**
 * Phase: the three single templates over HTTP, from the contract's own
 * fixtures. HARNESS ONLY. A smoke render, not conformance: the view cases'
 * markup is a later unit (tests/contract-adapter/).
 *
 * Seeds one document each from the pinned contract's fixtures/service/full.json,
 * fixtures/case-study/full.json and fixtures/post/full.json: each `document`
 * value goes to its native place (the title, the excerpt, the body, the
 * featured image, the categories and the date) or to its generated ACF field
 * through update_field(). Named media become real attachments with the
 * fixture's alt text; a related or listed service becomes a published
 * service. Then it requests single-service.php, single-work.php and
 * single-post.php from the harness's PHP server and checks each answers 200
 * and draws every seeded value the template draws. PHP diagnostics on the
 * server are caught by run.sh's debug.log check, as in every phase.
 *
 * Also over HTTP: the post's date in the site's language (en-GB "12 March
 * 2026", en-US "March 12, 2026") on the post and its topic's archive; the
 * "Uncategorised" archive answering 404; a published team member with no
 * posts having an author page; a service whose body holds a shortcode and a
 * video address (the intro runs no the_content filter); a page whose
 * testimonials showcase holds a 4.5 rating (the half star; labels.rating
 * then "{n} of {N}", markup/card.json); and the contract's search route,
 * /search/?q= with its second page, beside WordPress's /?s=, giving way to a
 * page published at /search/.
 *
 * @package Salt\Tests\RealAcf
 */

require __DIR__ . '/wp.php';
require __DIR__ . '/seed.php';

/**
 * Request a page and check it answers 200 and draws every expected fragment.
 *
 * @param string                $what   What is being checked.
 * @param int                   $id     Post ID.
 * @param array<string,string>  $expect Label => fragment that must appear.
 * @param array<string,string>  $absent Label => fragment that must not.
 * @return string The body.
 */
function salt_harness_single_check( string $what, int $id, array $expect, array $absent = array() ): string {
	$url                   = (string) get_permalink( $id );
	list( $status, $body ) = salt_harness_get( $url );
	$missing               = array_keys( array_filter( $expect, static fn( string $fragment ): bool => ! str_contains( $body, $fragment ) ) );
	$present               = array_keys( array_filter( $absent, static fn( string $fragment ): bool => str_contains( $body, $fragment ) ) );
	salt_harness_result(
		200 === $status && array() === $missing && array() === $present,
		$what,
		sprintf(
			'%s answered %d; draws %d of %d seeded values%s%s',
			str_replace( home_url(), '', $url ),
			$status,
			count( $expect ) - count( $missing ),
			count( $expect ),
			array() === $missing ? '' : '; MISSING ' . implode( ', ', $missing ),
			array() === $present ? '' : '; DRAWN BUT MUST NOT BE ' . implode( ', ', $present )
		)
	);
	return $body;
}

salt_harness_seed_menus();

// ── The service (fixtures/service/full.json) ─────────────────────────────────────────────────
$case    = salt_harness_fixture( 'service/full' );
$doc     = $case['document'];
$media   = (array) ( $case['media'] ?? array() );
$seeded  = salt_harness_seed_service( $case );
$service = $seeded['id'];
$related = $seeded['related'][0];
$enquire = $seeded['enquire'];
$expect  = array(
	'title'               => '>' . esc_html( $doc['title'] ) . '</h1>',
	'summary'             => esc_html( $doc['summary'] ),
	'price'               => esc_html( $doc['priceFrom'] ),
	'cta'                 => esc_html( $doc['cta']['label'] ),
	'cta to its document' => 'href="' . esc_url( salt_contract_url( (string) get_permalink( $enquire ) ) ) . '"',
	'intro paragraph 1'   => '<p>Every plan starts with a visit, a soil test and a long conversation about how you use the garden.</p>',
	'intro paragraph 2'   => '<p>We draw two options, agree one, then plant it ourselves.</p>',
);
foreach ( $doc['benefits'] as $i => $benefit ) {
	$expect[ "benefit {$i}" ] = esc_html( $benefit );
}
foreach ( $doc['related'] as $i => $item ) {
	$expect[ "related {$i} title" ]   = esc_html( $item['title'] );
	$expect[ "related {$i} summary" ] = esc_html( $item['text'] );
	$expect[ "related {$i} image" ]   = 'alt="' . esc_attr( $media[ $item['image'] ]['alt'] ) . '"';
}
$body = salt_harness_single_check(
	'single-service.php draws the contract\'s service/full',
	$service,
	$expect
);
// The rc.8 service/full intro contains two paragraphs and no heading.
$wrapper    = '<div class="salt-service__intro"><div class="salt-rich-text">';
$intro      = (string) strstr( (string) substr( $body, (int) strpos( $body, $wrapper ) ), '</div>', true );
$paragraphs = array( $expect['intro paragraph 1'], $expect['intro paragraph 2'] );
$drawn      = count( array_filter( $paragraphs, static fn( string $p ): bool => str_contains( $intro, $p ) ) );
$heading    = 1 === preg_match( '/<h[23][\s>]/i', $intro );
salt_harness_result(
	str_contains( $body, $wrapper ) && 2 === $drawn && ! $heading,
	'the service intro draws its two paragraphs and no h2 or h3',
	sprintf( '%d of the 2 paragraphs in the intro; h2 or h3 in the intro: %s', $drawn, $heading ? 'YES' : 'none' )
);
salt_harness_info( 'stored body: ' . wp_json_encode( get_post_field( 'post_content', $service, 'raw' ) ) );

// The intro runs no the_content filter: no shortcode, no oEmbed, no other filter.
$probe = (int) wp_insert_post(
	array(
		'post_type'    => 'service',
		'post_status'  => 'publish',
		'post_title'   => 'Harness intro probe',
		'post_content' => "First paragraph with <strong>bold</strong>.\n\n[gallery ids=\"{$seeded['related'][0]}\"]\n\nhttps://www.youtube.com/watch?v=abc123\n\n<img src=\"x.jpg\" alt=\"\">",
	)
);
salt_harness_single_check(
	'the service intro: paragraphs added, its list kept, no shortcode or embed',
	$probe,
	array(
		'paragraphs added (wpautop)' => '<p>First paragraph with <strong>bold</strong>.</p>',
		'the shortcode left as text' => '[gallery ids=',
		'the video address as text'  => '<p>https://www.youtube.com/watch?v=abc123</p>',
	),
	array(
		'a gallery' => 'class="gallery',
		'an embed'  => '<iframe',
		'an image'  => 'x.jpg',
	)
);

// ── The case study (fixtures/case-study/full.json) ───────────────────────────────────────────
$case   = salt_harness_fixture( 'case-study/full' );
$doc    = $case['document'];
$media  = (array) ( $case['media'] ?? array() );
$work   = salt_harness_seed_case_study( $case );
$expect = array(
	'title'          => '>' . esc_html( $doc['title'] ) . '</h1>',
	'summary'        => esc_html( $doc['summary'] ),
	'client'         => esc_html( $doc['client'] ),
	'featured image' => 'alt="' . esc_attr( $media[ $doc['image'] ]['alt'] ) . '"',
	'challenge'      => 'forty years of bramble and ash saplings',
	'solution'       => 'We cleared the garden by hand',
	'solution h3'    => '<h3>Planting for the caf',
	'solution bold'  => '<strong>salad and herbs</strong>',
	'externalUrl'    => 'href="' . esc_url( $doc['externalUrl'] ) . '"',
);
foreach ( $doc['results'] as $i => $row ) {
	$expect[ "result {$i} stat" ]  = esc_html( $row['stat'] );
	$expect[ "result {$i} label" ] = esc_html( $row['label'] );
}
foreach ( $doc['gallery'] as $name ) {
	$expect[ "gallery {$name}" ] = 'alt="' . esc_attr( $media[ $name ]['alt'] ) . '"';
}
foreach ( $doc['services'] as $i => $item ) {
	$expect[ "service {$i}" ] = esc_html( $item['title'] );
}
salt_harness_single_check( 'single-work.php draws the contract\'s case-study/full', $work, $expect );
salt_harness_info( 'details is stored but not drawn (M4): get_field returns ' . count( (array) get_field( 'details', $work ) ) . ' rows' );

// ── The post (fixtures/post/full.json) ───────────────────────────────────────────────────────
$case   = salt_harness_fixture( 'post/full' );
$doc    = $case['document'];
$media  = (array) ( $case['media'] ?? array() );
$seeded = salt_harness_seed_post( $case );
$post   = $seeded['id'];
$member = $seeded['member'];
salt_harness_single_check(
	'single-post.php draws the contract\'s post/full',
	$post,
	array(
		'title'           => '>' . esc_html( $doc['title'] ) . '</h1>',
		'date'            => 'datetime="' . $doc['date'] . '"',
		// The badge is the primary topic (the fixture's category), not merely the first topic.
		'primary topic'   => esc_html( $doc['category']['title'] ) . '</a></p>',
		'credited author' => '>' . esc_html( $doc['author']['name'] ) . '</a>',
		'author role'     => esc_html( $doc['author']['role'] ),
		'author photo'    => 'alt="' . esc_attr( $media[ $doc['author']['photo'] ]['alt'] ) . '"',
		'featured image'  => 'alt="' . esc_attr( $media[ $doc['featuredImage'] ]['alt'] ) . '"',
		'body'            => 'Most gardeners reach for a bottle of feed',
		'body h2'         => '<h2>Why compost does the heavy lifting</h2>',
		'body bold'       => '<strong>well-rotted</strong>',
	)
);
salt_harness_result( (int) get_post_field( 'post_author', $post ) === $member, 'credit is the native post author' );

// ── Dates follow the site's language (the founder's ruling of 19/11/2026) ────────────────────
// The site keeps WordPress's stock Date Format setting ("F j, Y"), so the theme takes the
// language's long date (salt_date_format()): on the post and its topic's archive (the
// contract's search results draw no date, markup/search.json).
global $wpdb;
update_option( 'WPLANG', '' ); // Makes sure the row exists.
$day     = date_create_immutable( $doc['date'] . ' 09:00:00', wp_timezone() );
$archive = (string) get_term_link( (int) get_field( 'primaryTopic', $post ), 'category' );
foreach ( array(
	'en_GB' => $day->format( 'j F Y' ),
	''      => $day->format( 'F j, Y' ),
) as $salt_harness_locale => $salt_harness_text ) {
	// update_option() refuses a language with no installed pack, and the harness cannot download
	// one, so the row is written as-is: get_locale() then reads it, and the theme takes the long
	// date from PHP intl (with the pack, WordPress's own en_GB format, "j F Y", says the same).
	$wpdb->update( $wpdb->options, array( 'option_value' => $salt_harness_locale ), array( 'option_name' => 'WPLANG' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The harness's own throwaway site.
	wp_cache_delete( 'alloptions', 'options' );
	$drawn = array();
	foreach ( array(
		'the post'          => (string) get_permalink( $post ),
		'its topic archive' => $archive,
	) as $where => $address ) {
		list( $status, $body ) = salt_harness_get( $address );
		$drawn[ $where ]       = 200 === $status && str_contains( $body, '>' . $salt_harness_text . '</time>' );
	}
	salt_harness_result(
		! in_array( false, $drawn, true ),
		sprintf( 'an %s site draws the post\'s date as "%s"', '' === $salt_harness_locale ? 'en-US' : 'en-GB', $salt_harness_text ),
		implode( '; ', array_map( static fn( string $where, bool $ok ): string => $where . ( $ok ? ' draws it' : ' DOES NOT' ), array_keys( $drawn ), $drawn ) )
	);
}
$wpdb->update( $wpdb->options, array( 'option_value' => '' ), array( 'option_name' => 'WPLANG' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- As above.
wp_cache_delete( 'alloptions', 'options' );

// ── The built-in "Uncategorised" topic's archive is not found (the founder's ruling) ─────────
$default                = (int) get_option( 'default_category' );
$filed                  = (int) wp_insert_post(
	array(
		'post_type'     => 'post',
		'post_status'   => 'publish',
		'post_title'    => 'Harness: filed under the default category',
		'post_category' => array( $default ),
	)
);
list( $default_status ) = salt_harness_get( (string) get_term_link( $default, 'category' ) );
list( $topic_status )   = salt_harness_get( $archive );
salt_harness_result(
	404 === $default_status && 200 === $topic_status && $filed > 0,
	'the "Uncategorised" archive answers 404 and a topic\'s archive 200',
	sprintf( '%s answered %d, with a post in it; %s answered %d', str_replace( home_url(), '', (string) get_term_link( $default, 'category' ) ), $default_status, str_replace( home_url(), '', $archive ), $topic_status )
);

// ── A published team member's author page answers with no posts (kept) ──────────────────────
$lonely                              = salt_harness_team_member(
	array(
		'name' => 'Harness Nobody-Wrote',
		'href' => '/team/harness-nobody-wrote/',
	),
	array()
);
list( $lonely_status, $lonely_body ) = salt_harness_get( salt_team_profile_url( $lonely ) );
salt_harness_result(
	200 === $lonely_status && str_contains( $lonely_body, 'Harness Nobody-Wrote' ) && ! str_contains( $lonely_body, 'Latest posts' ),
	'a published team member with no posts has an author page',
	str_replace( home_url(), '', salt_team_profile_url( $lonely ) ) . ' answered ' . $lonely_status
);

// ── Half stars (testimonials.json rating, step 0.5) ──────────────────────────────────────────
$testimonial = (int) wp_insert_post(
	array(
		'post_type'   => 'testimonial',
		'post_status' => 'publish',
		'post_title'  => 'Harness half star',
	)
);
update_field( 'quote', 'Half a star short of perfect.', $testimonial );
update_field( 'rating', 4.5, $testimonial );
$page = (int) wp_insert_post(
	array(
		'post_type'   => 'page',
		'post_status' => 'publish',
		'post_title'  => 'Harness testimonials',
	)
);
update_field(
	'sections',
	array(
		array(
			'acf_fc_layout' => 'collection-showcase',
			'heading'       => 'What clients say',
			'source'        => 'testimonials',
			'layout'        => 'grid',
		),
	),
	$page
);
salt_harness_single_check(
	'a stored 4.5 draws four and a half stars',
	$page,
	array(
		'the quote'                              => 'Half a star short of perfect.',
		'90% of five stars filled (data-fill)'   => 'data-fill="90"',
		'the label (4.5, the founder\'s ruling)' => 'aria-label="Rated 4.5 of 5"',
	)
);

// ── The contract's search route, /search/?q= (markup/search-form.json) ──────────────────────
// salt_search_request() maps it onto WordPress's own search. Checked with pretty permalinks, as
// a live site has them (a page at /search/ is only reachable there); plain again afterwards.
update_option( 'permalink_structure', '/%postname%/' );
delete_option( 'rewrite_rules' );
for ( $i = 1; $i <= 13; $i++ ) {
	wp_insert_post(
		array(
			'post_type'   => 'post',
			'post_status' => 'publish',
			'post_title'  => sprintf( 'Harness quillwort %02d', $i ),
			'post_date'   => sprintf( '2026-01-%02d 09:00:00', $i ),
		)
	);
}
$per_page = (int) get_option( 'posts_per_page' );
$search   = static function ( string $path ): array {
	list( $status, $body ) = salt_harness_get( home_url( $path ) );
	preg_match_all( '#>(Harness quillwort \d\d)</a>#', $body, $titles );
	preg_match( "#<meta name=['\"]robots['\"] content=['\"]([^'\"]*)#", $body, $robots );
	return array(
		'status' => $status,
		'body'   => $body,
		'titles' => $titles[1],
		'robots' => $robots[1] ?? '',
	);
};
$first    = $search( salt_search_page_url( 'quillwort', 1 ) );
$second   = $search( salt_search_page_url( 'quillwort', 2 ) );
$core     = $search( '/?s=quillwort' );
$both     = array_unique( array_merge( $first['titles'], $second['titles'] ) );
salt_harness_result(
	200 === $first['status'] && 200 === $second['status'] && count( $first['titles'] ) === $per_page && count( $second['titles'] ) === 13 - $per_page && 13 === count( $both ),
	'/search/?q= serves the results, and &page=2 their second page',
	sprintf( '%s answered %d with %d results; %s answered %d with %d more; %d different posts of 13', salt_search_page_url( 'quillwort', 1 ), $first['status'], count( $first['titles'] ), salt_search_page_url( 'quillwort', 2 ), $second['status'], count( $second['titles'] ), count( $both ) )
);
salt_harness_result(
	200 === $core['status'] && $core['titles'] === $first['titles'] && '' !== $first['robots'] && str_contains( $first['robots'], 'noindex' ) && $core['robots'] === $first['robots'] && $second['robots'] === $first['robots'],
	'WordPress\'s /?s= still answers with the same results and robots',
	sprintf( '/?s= answered %d with %d results; robots "%s" on /search/, "%s" on /?s=', $core['status'], count( $core['titles'] ), $first['robots'], $core['robots'] )
);
$marked = $search( salt_search_page_url( '<b>quillwort</b>', 1 ) );
salt_harness_result(
	200 === $marked['status'] && ! str_contains( $marked['body'], '<b>quillwort' ) && str_contains( $marked['body'], '&lt;b&gt;quillwort' ),
	'markup in q is drawn as text',
	'answered ' . $marked['status'] . '; <b> ' . ( str_contains( $marked['body'], '<b>quillwort' ) ? 'DRAWN AS MARKUP' : 'escaped' )
);
$owner = (int) wp_insert_post(
	array(
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'Harness page at search',
		'post_name'    => 'search',
		'post_content' => 'The site\'s own page at /search/.',
	)
);
$owned = $search( '/search/?q=quillwort' );
salt_harness_result(
	200 === $owned['status'] && str_contains( $owned['body'], 'Harness page at search' ) && array() === $owned['titles'],
	'a page published at /search/ is served there, not the search',
	sprintf( '/search/?q=quillwort answered %d; the page %s; %d search results', $owned['status'], str_contains( $owned['body'], 'Harness page at search' ) ? 'drawn' : 'NOT DRAWN', count( $owned['titles'] ) )
);
wp_delete_post( $owner, true );
update_option( 'permalink_structure', '' );
delete_option( 'rewrite_rules' );

// Submit a post password to core on the disposable site, just as the form does.
$response = wp_remote_post(
	site_url( 'wp-login.php?action=postpass' ),
	array(
		'body'        => array( 'post_password' => 'harness-secret' ),
		'redirection' => 0,
	)
);
$cookies  = wp_remote_retrieve_cookies( $response );
$front    = get_option( 'show_on_front' );
$home_id  = get_option( 'page_on_front' );
foreach ( array(
	'single-work.php' => array( $work, 'forty years of bramble and ash saplings', 'CreativeWork' ),
	'single-post.php' => array( $post, 'Most gardeners reach for a bottle of feed', 'BlogPosting' ),
	'page.php'        => array( $page, 'Half a star short of perfect.', 'What clients say' ),
	'front-page.php'  => array( $page, 'Half a star short of perfect.', 'What clients say' ),
) as $template => list( $id, $content, $extra ) ) {
	if ( 'front-page.php' === $template ) {
		update_option( 'page_on_front', $page );
		update_option( 'show_on_front', 'page' );
	}
	wp_update_post(
		array(
			'ID'            => $id,
			'post_password' => 'harness-secret',
		)
	);
	salt_harness_single_check(
		$template . ' shows the title and password form without private content',
		$id,
		array(
			'title' => esc_html( get_post_field( 'post_title', $id, 'raw' ) ) . '</h1>',
			'form'  => 'name="post_password"',
		),
		array(
			'body'              => $content,
			'section or schema' => $extra,
		)
	);
	$response = wp_remote_get( get_permalink( $id ), array( 'cookies' => $cookies ) );
	$unlocked = wp_remote_retrieve_body( $response );
	salt_harness_result( str_contains( $unlocked, $content ) && ! str_contains( $unlocked, 'name="post_password"' ), $template . ' renders its content with the valid core cookie' );
	// Both views share the address, so a cache may keep neither (salt_protected_view_no_cache()).
	salt_harness_result(
		str_contains( (string) wp_remote_retrieve_header( wp_remote_get( get_permalink( $id ) ), 'cache-control' ), 'no-store' ) && str_contains( (string) wp_remote_retrieve_header( $response, 'cache-control' ), 'no-store' ),
		$template . ' tells caches to store neither its locked nor its unlocked view'
	);
	wp_update_post(
		array(
			'ID'            => $id,
			'post_password' => '',
		)
	);
	salt_harness_result( ! str_contains( (string) wp_remote_retrieve_header( wp_remote_get( get_permalink( $id ) ), 'cache-control' ), 'no-store' ), $template . ' may be cached again once its password is cleared' );
}
update_option( 'show_on_front', $front );
update_option( 'page_on_front', $home_id );

$fixture = salt_harness_fixture( 'service/full' );
$item    = $fixture['document']['related'][0];
wp_update_post(
	array(
		'ID'            => $related,
		'post_password' => 'harness-secret',
	)
);
foreach ( array(
	'anonymous' => array(),
	'unlocked'  => $cookies,
) as $visitor => $jar ) {
	$listing = wp_remote_retrieve_body( wp_remote_get( get_permalink( $service ), array( 'cookies' => $jar ) ) );
	salt_harness_result(
		str_contains( $listing, esc_html( $fixture['document']['title'] ) ) && ! str_contains( $listing, esc_html( $item['text'] ) ) && ! str_contains( $listing, 'alt="' . esc_attr( $fixture['media'][ $item['image'] ]['alt'] ) . '"' ),
		'protected related service exposes no summary or image: ' . $visitor
	);
}
wp_update_post(
	array(
		'ID'            => $related,
		'post_password' => '',
	)
);

// ── Password-protected sector and service: the title and core's form, nothing else ─────────
// With sector pages on for this block alone, and everything it seeds taken away after it.
$modules = array(
	'field_salt_options_modules_sector'       => get_field( 'field_salt_options_modules_sector', 'option', false ),
	'field_salt_options_modules_sector_pages' => get_field( 'field_salt_options_modules_sector_pages', 'option', false ),
);
$case    = salt_harness_fixture( 'sector/full' );
$doc     = $case['document'];
$media   = (array) ( $case['media'] ?? array() );
$sector  = salt_harness_seed_sector( $case );
$hidden  = array(
	'summary'                => esc_html( $doc['summary'] ),
	'intro'                  => 'We plan the heavy work for the holidays',
	'featured image'         => 'alt="' . esc_attr( $media[ $doc['featuredImage'] ]['alt'] ) . '"',
	'case-study card'        => esc_html( $doc['caseStudies'][0]['title'] ),
	'case studies\' heading' => 'id="sector__case-studies-heading"',
);
salt_harness_single_check( 'single-sector.php draws the sector with no password set', $sector, array( 'title' => '>' . esc_html( $doc['title'] ) . '</h1>' ) + $hidden );
wp_update_post(
	array(
		'ID'            => $sector,
		'post_password' => 'harness-secret',
	)
);
salt_harness_single_check(
	'a password-protected sector draws its title and the password form, and nothing of its body, summary, image or case studies',
	$sector,
	array(
		'title'         => esc_html( $doc['title'] ) . '</h1>',
		'password form' => 'name="post_password"',
	),
	$hidden
);
foreach ( get_posts(
	array(
		'post_type'   => 'work',
		'numberposts' => -1,
		'meta_key'    => 'sectorRecord', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- The harness's own few posts.
		'meta_value'  => (string) $sector, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- The harness's own few posts.
		'fields'      => 'ids',
	)
) as $seeded_work ) {
	wp_delete_post( (int) $seeded_work, true );
}
wp_delete_post( $sector, true );
foreach ( $modules as $key => $value ) {
	update_field( $key, $value, 'option' );
}

$case = salt_harness_fixture( 'service/full' );
$doc  = $case['document'];
wp_update_post(
	array(
		'ID'            => $service,
		'post_password' => 'harness-secret',
	)
);
salt_harness_single_check(
	'a password-protected service draws its title and the password form, and nothing of its body, summary, benefits, price, related services or schema',
	$service,
	array(
		'title'         => esc_html( $doc['title'] ) . '</h1>',
		'password form' => 'name="post_password"',
	),
	array(
		'summary'          => esc_html( $doc['summary'] ),
		'intro'            => 'Every plan starts with a visit',
		'benefit'          => esc_html( $doc['benefits'][0] ),
		'price'            => esc_html( $doc['priceFrom'] ),
		'related services' => esc_html( $doc['related'][0]['title'] ),
		'Service schema'   => '#service"',
	)
);
wp_update_post(
	array(
		'ID'            => $service,
		'post_password' => '',
	)
);

salt_harness_exit();
