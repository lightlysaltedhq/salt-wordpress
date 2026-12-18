// The theme's pages under its own CSP, in Chromium (HARNESS ONLY, run by
// run.sh): what the policy refuses shows up only in a real browser.
//
//  - WordPress core's speculation rules (printed on pretty permalinks)
//    carry the request's nonce, so their hash joins the CSP and it lets
//    them in: the console has no refusal for them.
//  - A locations map: before consent nothing of MapLibre loads; with
//    consent it loads MapLibre's CSP build, whose worker runs from the
//    theme's own file (no blob: worker, which the CSP would refuse), and
//    the map draws its raster tiles (answered here, one colour) on its
//    canvas.
//    The map adds no CSP refusal of any kind (MapLibre styles its marker
//    and canvas through the CSSOM, which the CSP allows).
//  - Map settings that are not addresses load nothing.
//  - Behind a page cache (Breeze, Varnish, a CDN), which stores a render's
//    header and HTML together and serves them to every visitor: two renders
//    of the page send the same CSP, with no nonce in it, so either cached
//    copy allows the same scripts. Replayed as a cache hit, a script that
//    copied the cached page's nonce is refused, and the theme's own inline
//    scripts (the pre-paint init script, the maps settings) still run.
//  - The page carries that policy itself, in a <meta> right after <meta
//    charset> (less frame-ancestors, which a meta policy ignores), so a
//    cache that serves the stored page without PHP's headers (Breeze's own
//    file cache) still refuses the copied nonce, and the theme's own inline
//    scripts still run (ID-4452).
/* global document, window */
import { execFileSync } from 'node:child_process';
import { deflateSync, crc32 } from 'node:zlib';
import { chromium } from 'playwright';

const php = process.env.SALT_HARNESS_PHP_BIN;
const site = ( ...args ) => execFileSync( php, [ new URL( './php/csp-page.php', import.meta.url ).pathname, ...args ], { encoding: 'utf8' } ).trim();
let failures = 0;
const result = ( ok, check, detail = '' ) => {
	failures += ok ? 0 : 1;
	console.log( `${ ok ? 'PASS' : 'FAIL' } ${ check }${ detail ? `: ${ detail }` : '' }` );
};

// A 256-pixel square PNG of one colour: the tile every request is answered with.
const TILE_RGB = [ 200, 40, 120 ];
const tile = ( () => {
	const chunk = ( type, data ) => {
		const head = Buffer.alloc( 4 );
		head.writeUInt32BE( data.length );
		const body = Buffer.concat( [ Buffer.from( type ), data ] );
		const crc = Buffer.alloc( 4 );
		crc.writeUInt32BE( crc32( body ) );
		return Buffer.concat( [ head, body, crc ] );
	};
	const header = Buffer.alloc( 13 );
	header.writeUInt32BE( 256, 0 );
	header.writeUInt32BE( 256, 4 );
	header.set( [ 8, 2, 0, 0, 0 ], 8 );
	const row = Buffer.concat( [ Buffer.from( [ 0 ] ), Buffer.from( Array.from( { length: 256 }, () => TILE_RGB ).flat() ) ] );
	const pixels = Buffer.concat( Array.from( { length: 256 }, () => row ) );
	return Buffer.concat( [ Buffer.from( [ 137, 80, 78, 71, 13, 10, 26, 10 ] ), chunk( 'IHDR', header ), chunk( 'IDAT', deflateSync( pixels ) ), chunk( 'IEND', Buffer.alloc( 0 ) ) ] );
} )();

// Every CSP refusal on the page, as the browser reports it.
const watchRefusals = () => {
	window.saltHarnessRefusals = [];
	document.addEventListener( 'securitypolicyviolation', ( e ) => window.saltHarnessRefusals.push( `${ e.effectiveDirective } ${ e.blockedURI } at ${ e.sourceFile }:${ e.lineNumber }` ) );
};

const url = site( 'seed' );
const browser = await chromium.launch();
try {
	// Behind a page cache: each render as a cache stores it.
	const stored = [];
	for ( const render of [ 1, 2 ] ) {
		const r = await fetch( url );
		stored.push( { render, status: r.status, type: r.headers.get( 'content-type' ) || '', csp: r.headers.get( 'content-security-policy' ) || '', body: await r.text() } );
	}
	const [ first, second ] = stored;
	result( 200 === first.status && first.csp === second.csp && /frame-ancestors 'self'/.test( first.csp ) && ! /nonce-|sha256-|default-src|script-src|style-src/.test( first.csp ), 'two renders send the same replayable header', first.csp );
	for ( const [ method, path, status ] of [ [ 'HEAD', '/', 200 ], [ 'GET', '/', 200 ], [ 'GET', '/?s=salt', 200 ], [ 'GET', '/salt-missing-page/', 404 ], [ 'GET', '/feed/', 200 ] ] ) {
		const r = await fetch( new URL( path, url ), { method } );
		result( status === r.status && first.csp === r.headers.get( 'content-security-policy' ), `${ method } ${ path } sends the same reusable header`, `${ r.status }` );
	}
	const fallback = await fetch( `${ url }?salt_no_charset=1` );
	const fallbackPolicy = fallback.headers.get( 'content-security-policy' ) || '';
	result( '1' === fallback.headers.get( 'x-salt-fallback-count' ) && /script-src 'self' 'sha256-/.test( fallbackPolicy ) && ! /nonce-/.test( fallbackPolicy ) && ! /http-equiv="Content-Security-Policy"/i.test( await fallback.text() ), 'missing charset: hash header and one diagnostic' );
	const plain = await browser.newPage();
	await plain.addInitScript( watchRefusals );
	const unbuffered = await plain.goto( `${ url }?salt_unbuffered=1`, { waitUntil: 'networkidle' } );
	const noncePolicy = await plain.locator( 'meta[http-equiv="Content-Security-Policy"]' ).getAttribute( 'content' );
	const guarded = await plain.evaluate( () => ! window.saltHarnessInjected && 'reduce' === document.documentElement.dataset.motion && window.saltHarnessRefusals.some( ( r ) => r.startsWith( 'script-src' ) ) );
	result( guarded && first.csp === unbuffered.headers()[ 'content-security-policy' ] && /script-src 'self' 'nonce-/.test( noncePolicy ), 'without the buffer only the meta holds a nonce and only stamped scripts run' );
	await plain.close();
	// A cache hit on the first copy, with a script that copied its nonce.
	const copied = ( /<script[^>]*\snonce="([^"]+)"/.exec( first.body ) || [] )[ 1 ] || '';
	const replay = await browser.newContext();
	await replay.addInitScript( watchRefusals );
	await replay.route( url, ( route ) => route.fulfill( {
		status: first.status,
		headers: { 'content-type': first.type, 'content-security-policy': first.csp },
		body: first.body.replace( /<body[^>]*>/, ( tag ) => `${ tag }<script nonce="${ copied }">window.saltHarnessInjected = true;</script>` ),
	} ) );
	const hit = await replay.newPage();
	await hit.goto( url, { waitUntil: 'networkidle' } );
	const seen = await hit.evaluate( () => ( {
		injected: true === window.saltHarnessInjected,
		motion: document.documentElement.getAttribute( 'data-motion' ),
		maps: 'object' === typeof window.saltMaps && null !== window.saltMaps,
		refused: window.saltHarnessRefusals.filter( ( r ) => r.startsWith( 'script-src' ) ),
	} ) );
	result( '' !== copied && ! seen.injected && 1 === seen.refused.length, 'a cache hit: a script that copied the cached page\'s nonce is refused', `ran: ${ seen.injected }; script refusals: ${ seen.refused.join( ' | ' ) || 'none' }` );
	result( 'reduce' === seen.motion && seen.maps, 'a cache hit: the theme\'s own inline scripts run (pre-paint init, maps settings)', JSON.stringify( { motion: seen.motion, maps: seen.maps } ) );
	await replay.close();

	// The page must enforce the full policy even when the header is lost.
	const head = ( /<head[^>]*>([\s\S]*?)<\/head>/.exec( first.body ) || [] )[ 1 ] || '';
	const metas = [ ...head.matchAll( /<meta\b[^>]*>/g ) ].map( ( m ) => m[ 0 ] );
	const attr = ( tag, name ) => ( new RegExp( `\\s${ name }="([^"]*)"` ).exec( tag ) || [] )[ 1 ];
	const decode = ( s ) => ( s || '' ).replace( /&apos;|&#0*39;/g, '\'' ).replace( /&quot;/g, '"' ).replace( /&amp;/g, '&' );
	const metaCsp = decode( attr( metas[ 1 ] || '', 'content' ) );
	const shared = first.csp.split( '; ' ).filter( ( d ) => ! /^(frame-ancestors|report-uri|sandbox)\b/i.test( d ) );
	result(
		undefined !== attr( metas[ 0 ] || '', 'charset' ) && 'Content-Security-Policy' === attr( metas[ 1 ] || '', 'http-equiv' ) && 'strict-origin-when-cross-origin' === attr( metas[ 2 ] || '', 'content' ) && shared.every( ( d ) => metaCsp.split( '; ' ).includes( d ) ) && /default-src 'self'/.test( metaCsp ) && /script-src 'self' 'sha256-/.test( metaCsp ) && ! /nonce-|frame-ancestors/.test( metaCsp ),
		'the full hash policy and referrer meta follow charset'
	);

	// A cache that serves the stored page without PHP's headers (Breeze's
	// own file cache): the page's <meta> policy still refuses a script that
	// copied the nonce, and the theme's own inline scripts still run.
	const bare = await browser.newContext();
	await bare.addInitScript( watchRefusals );
	await bare.route( url, ( route ) => route.fulfill( {
		status: first.status,
		headers: { 'content-type': first.type },
		body: first.body.replace( /<body[^>]*>/, ( tag ) => `${ tag }<script nonce="${ copied }">window.saltHarnessInjected = true;</script>` ),
	} ) );
	const headerless = await bare.newPage();
	await headerless.goto( url, { waitUntil: 'networkidle' } );
	const bareSeen = await headerless.evaluate( () => ( {
		injected: true === window.saltHarnessInjected,
		motion: document.documentElement.getAttribute( 'data-motion' ),
		maps: 'object' === typeof window.saltMaps && null !== window.saltMaps,
		refused: window.saltHarnessRefusals.filter( ( r ) => r.startsWith( 'script-src' ) ),
	} ) );
	result( '' !== copied && ! bareSeen.injected && 1 === bareSeen.refused.length && 'reduce' === bareSeen.motion && bareSeen.maps, 'a hit served without PHP\'s headers: the page\'s own <meta> policy refuses the copied nonce, and the theme\'s inline scripts run', JSON.stringify( { ran: bareSeen.injected, refusals: bareSeen.refused, motion: bareSeen.motion, maps: bareSeen.maps } ) );
	await bare.close();

	const context = await browser.newContext();
	// Tiles: the configured https host, answered here with one colour.
	let tiles = 0;
	await context.route( 'https://tiles.salt-harness.test/**', ( route ) => {
		tiles++;
		return route.fulfill( { status: 200, contentType: 'image/png', body: tile, headers: { 'access-control-allow-origin': '*' } } );
	} );
	// Keep the map the theme creates, with its drawing buffer kept, to read its canvas.
	await context.addInitScript( watchRefusals );
	await context.addInitScript( () => {
		let library;
		Object.defineProperty( window, 'maplibregl', {
			configurable: true,
			get: () => library,
			set: ( value ) => {
				const Base = value.Map;
				value.Map = class extends Base {
					constructor( options ) {
						super( { ...options, canvasContextAttributes: { preserveDrawingBuffer: true } } );
						window.saltHarnessMap = this;
					}
				};
				library = value;
			},
		} );
	} );
	const page = await context.newPage();
	const requests = [];
	const workers = [];
	page.on( 'request', ( r ) => requests.push( r.url() ) );
	page.on( 'worker', ( w ) => workers.push( w.url() ) );
	const errors = [];
	page.on( 'console', ( m ) => m.type() === 'error' && errors.push( m.text() ) );
	page.on( 'pageerror', ( e ) => errors.push( e.message ) );
	const response = await page.goto( url, { waitUntil: 'networkidle' } );
	result( first.csp === response.headers()[ 'content-security-policy' ] && metaCsp === await page.locator( 'meta[http-equiv="Content-Security-Policy"]' ).getAttribute( 'content' ), 'the page carries stable header and hash policies', url );

	// Speculation rules.
	const rules = await page.evaluate( () => [ ...document.querySelectorAll( 'script[type=speculationrules]' ) ].map( ( s ) => ( { nonce: s.nonce, rules: s.textContent.trim().slice( 0, 60 ) } ) ) );
	result( rules.length === 1 && rules[ 0 ].nonce !== '' && rules[ 0 ].rules.startsWith( '{' ), 'core\'s speculation rules are printed with the nonce', JSON.stringify( rules ) );
	const refused = errors.filter( ( e ) => /speculation rules|speculationrules/i.test( e ) );
	result( refused.length === 0, 'the CSP refuses no speculation rules', refused.join( ' | ' ) );

	// The map, before consent.
	const loaded = () => requests.filter( ( u ) => /\/maps\/maplibre/.test( u ) );
	const maps = await page.locator( '.salt-map' ).evaluateAll( ( els ) => els.map( ( e ) => e.dataset.zoom ) );
	result( maps.includes( '15' ) && maps.includes( '14' ), 'the offices\' maps: the stored zoom and the fallback', JSON.stringify( maps ) );
	// The map sits in its office's closed disclosure: a click as a visitor's.
	const load = () => page.locator( '.salt-map__load' ).first().evaluate( ( button ) => button.click() );
	await load();
	await page.waitForTimeout( 500 );
	result( loaded().length === 0 && tiles === 0 && await page.locator( '.salt-map__notice' ).count() > 0, 'before consent: the notice, and nothing of MapLibre or a tile loads', requests.filter( ( u ) => /maplibre|tiles\./.test( u ) ).join( ', ' ) );

	// With consent (a consent management plugin's grant, as the WP Consent API exposes it).
	await page.evaluate( () => {
		window.wp_consent_type = 'optin';
		window.wp_has_consent = ( category ) => category === 'marketing';
	} );
	const refusalsBefore = await page.evaluate( () => window.saltHarnessRefusals.length );
	await load();
	const drawn = await page.waitForFunction( () => window.saltHarnessMap && window.saltHarnessMap.loaded() && window.saltHarnessMap.areTilesLoaded(), null, { timeout: 20000 } ).then( () => true, () => false );
	const workerUrls = workers.join( ', ' );
	result( workers.length > 0 && workers.every( ( w ) => w.startsWith( new URL( url ).origin + '/' ) && /\/maps\/maplibre-worker\.[0-9a-f]+\.js$/.test( w ) ), 'MapLibre\'s worker runs from the theme\'s own file', workerUrls || '(no worker)' );
	const pixel = drawn ? await page.evaluate( () => {
		const canvas = window.saltHarnessMap.getCanvas();
		const copy = document.createElement( 'canvas' );
		copy.width = canvas.width;
		copy.height = canvas.height;
		const context2d = copy.getContext( '2d' );
		context2d.drawImage( canvas, 0, 0 );
		return [ ...context2d.getImageData( 10, 10, 1, 1 ).data ].slice( 0, 3 );
	} ) : [];
	result( drawn && tiles > 0 && pixel.every( ( c, i ) => Math.abs( c - TILE_RGB[ i ] ) <= 4 ), 'a consented map draws its tiles on its canvas', `${ tiles } tiles served; canvas pixel ${ JSON.stringify( pixel ) }` );
	const blocked = errors.filter( ( e ) => /worker|blob:|Content Security Policy/i.test( e ) && ! /Applying inline style/.test( e ) );
	result( blocked.length === 0, 'the CSP refuses no worker and no blob:', blocked.join( ' | ' ) );
	// The page's own refusals at load (core's inline styles, the band
	// wrapper's style attribute) are not the map's: a drawn map adds none.
	const refusedByMap = await page.evaluate( ( from ) => window.saltHarnessRefusals.slice( from ), refusalsBefore );
	result( drawn && refusedByMap.length === 0, 'a consented map adds no CSP refusal (style, script or worker)', refusedByMap.join( ' | ' ) || `none; ${ refusalsBefore } at page load` );
	await context.close();

	// Map settings that are not addresses (another script overwrote them):
	// a consented click loads nothing and shows the facade's error message.
	const tampered = await browser.newContext();
	await tampered.addInitScript( () => {
		Object.defineProperty( window, 'saltMaps', { get: () => ( { maplibre: { src: '/x' }, worker: [ 'elsewhere' ] } ), set: () => {} } );
		window.wp_consent_type = 'optin';
		window.wp_has_consent = ( category ) => category === 'marketing';
	} );
	const odd = await tampered.newPage();
	const oddRequests = [];
	odd.on( 'request', ( r ) => oddRequests.push( r.url() ) );
	await odd.goto( url, { waitUntil: 'networkidle' } );
	const before = oddRequests.length;
	await odd.locator( '.salt-map__load' ).first().evaluate( ( button ) => button.click() );
	await odd.waitForTimeout( 1000 );
	const after = oddRequests.slice( before );
	result( after.length === 0 && await odd.locator( '.salt-map__notice' ).count() > 0, 'map settings that are not addresses: nothing loads, the error message shows', after.join( ', ' ) || 'no request' );
	await tampered.close();
} finally {
	await browser.close();
	site( 'restore' );
}
process.exit( failures ? 1 : 0 );
