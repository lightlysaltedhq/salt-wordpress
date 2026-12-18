// Breeze under the theme's CSP, in Chromium (HARNESS ONLY, run by run.sh).
// Cloudways installs Breeze on every site with Preload Links on, and Breeze
// prints its prefetch settings as an inline script WordPress builds
// (breeze-prefetch-js-extra). The theme stamps that one script, so on a page
// WordPress builds (not one Breeze's page cache serves):
//
//  - the page carries the theme's CSP and Breeze's settings script carries
//    the request's nonce;
//  - the browser refuses no script, and Breeze's settings are defined;
//  - hovering a link adds Breeze's prefetch, with no JavaScript error;
//  - Breeze can capture the shared policy, but Salt keeps the defensive
//    filter for a child's missing-charset fallback.
//
// Without the stamp the browser refuses the script and each hover throws
// "breeze_prefetch is not defined". php/breeze.php turns Breeze on, and off
// again whatever happens here.
/* global document, window */
import { execFileSync } from 'node:child_process';
import { chromium } from 'playwright';

const php = process.env.SALT_HARNESS_PHP_BIN;
const site = ( ...args ) => execFileSync( php, [ new URL( './php/breeze.php', import.meta.url ).pathname, ...args ], { encoding: 'utf8' } ).trim();
let failures = 0;
const result = ( ok, check, detail = '' ) => {
	failures += ok ? 0 : 1;
	console.log( `${ ok ? 'PASS' : 'FAIL' } ${ check }${ detail ? `: ${ detail }` : '' }` );
};

for ( const cache of [ 'hit', 'miss' ] ) {
	for ( const [ scheme, mode, expected ] of [ [ 'https', 'on', 'max-age=300' ], [ 'http', 'on', null ], [ 'https', 'off', null ], [ 'https', 'withdraw', 'max-age=0' ] ] ) {
		const probe = await fetch( `${ process.env.SALT_HARNESS_URL }/salt-hsts/${ scheme }/${ mode }/${ cache }`, { redirect: 'manual', headers: { 'X-Forwarded-Proto': 'https' } } );
		const body = await probe.text();
		result( 200 === probe.status && ( 'hit' === cache ? 'Cached HTML' === body : body.includes( '<head>' ) ) && expected === probe.headers.get( 'strict-transport-security' ), `HSTS ${ scheme } ${ mode } ${ cache }`, `${ probe.status }` );
	}
}

const url = site( 'on' );
const browser = await chromium.launch();
try {
	const page = await browser.newPage();
	await page.addInitScript( () => {
		window.saltHarnessRefusals = [];
		document.addEventListener( 'securitypolicyviolation', ( e ) => window.saltHarnessRefusals.push( `${ e.effectiveDirective } ${ e.blockedURI }` ) );
	} );
	const errors = [];
	page.on( 'pageerror', ( e ) => errors.push( e.message ) );
	page.on( 'console', ( m ) => m.type() === 'error' && errors.push( m.text() ) );
	const response = await page.goto( url, { waitUntil: 'load' } );
	const csp = response.headers()[ 'content-security-policy' ] || '';
	const meta = await page.locator( 'meta[http-equiv="Content-Security-Policy"]' ).getAttribute( 'content' );
	result( /script-src 'self' 'sha256-/.test( meta ) && /frame-ancestors/.test( csp ), 'a page WordPress built carries the split CSP', response.headers()[ 'cache-provider' ] || '(no cache header)' );

	const seen = await page.evaluate( () => {
		const settings = document.getElementById( 'breeze-prefetch-js-extra' );
		return {
			printed: null !== settings,
			nonce: settings ? settings.nonce : '',
			defined: 'object' === typeof window.breeze_prefetch && null !== window.breeze_prefetch,
			refused: window.saltHarnessRefusals.filter( ( r ) => r.startsWith( 'script-src' ) ),
		};
	} );
	result( seen.printed && '' !== seen.nonce, 'Breeze\'s prefetch settings script is printed with the request\'s nonce', JSON.stringify( { printed: seen.printed, nonce: seen.nonce } ) );
	result( 0 === seen.refused.length && seen.defined, 'the CSP refuses no script and Breeze\'s settings are defined', seen.refused.join( ' | ' ) || `breeze_prefetch defined: ${ seen.defined }` );

	await page.locator( 'a.salt-logo' ).hover();
	const prefetched = await page.waitForFunction( () => document.querySelectorAll( 'link[rel=prefetch]' ).length > 0, null, { timeout: 5000 } ).then( () => true, () => false );
	const links = await page.evaluate( () => [ ...document.querySelectorAll( 'link[rel=prefetch]' ) ].map( ( l ) => l.href ) );
	result( prefetched && 0 === errors.length, 'hovering a link adds Breeze\'s prefetch, with no JavaScript or CSP error', errors.join( ' | ' ) || JSON.stringify( links ) );

	const raw = JSON.parse( site( 'unfiltered' ) ) || {};
	result( raw[ 'content-security-policy' ] === csp && ! /nonce-|sha256-/.test( csp ), 'without the filter Breeze captures only the reusable CSP', JSON.stringify( raw ) );
	const stored = JSON.parse( site( 'headers' ) ) || {};
	result( 'x-content-type-options' in stored && ! ( 'content-security-policy' in stored ), 'Breeze\'s captured header list holds the page-independent headers and no content-security-policy', JSON.stringify( stored ) );
} finally {
	await browser.close();
	site( 'off' );
}
process.exit( failures ? 1 : 0 );
