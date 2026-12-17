// The collection showcase's filter script in Chromium (run by run.sh, and on its own with
// `node tests/real-acf/filter.mjs`: it needs PHP and Playwright, not the site).
//
// The contract's runner cannot drive the filter's script, so these are this build's acceptance
// checks of assets/src/js/sections/filter.js against what salt-contract 3.2.0 says it does
// (markup/collection-showcase.json `script`, its filter rulings, and the changelog's "What each
// Salt owes"): the contract's own caption-card filter fixture as the adapter draws it, with the
// contract's salt.css and the script bundled from source, deferred, its status wording on its tag
// as salt_collection_filter_script_labels() puts it there.
//
//  - choosing a term: aria-pressed true on its button and false on the rest, each item whose
//    data-terms lacks it hidden, data-filtered on the root, the status written, ?show=<slug> in
//    the address by history.replaceState (no new history entry);
//  - choosing All: aria-pressed back on All, every item shown, data-filtered removed, ?show=
//    removed by replaceState, the restored count in the status;
//  - the swap fades the list out (160ms) before the items change; a choice made during the fade
//    replaces it;
//  - on load, ?show= is applied at once, with no motion and no status; a ?show= naming no drawn
//    term is All;
//  - under prefers-reduced-motion: reduce the swap is a cut: the items change at once and no
//    animation or transition runs.
/* global document, window */
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium } from 'playwright';

const root = path.resolve( path.dirname( fileURLToPath( import.meta.url ) ), '../..' );
const php = process.env.SALT_HARNESS_PHP_BIN || 'php';
let failures = 0;
const result = ( ok, check, detail = '' ) => {
	failures += ok ? 0 : 1;
	console.log( `${ ok ? 'PASS' : 'FAIL' } ${ check }${ detail ? `: ${ detail }` : '' }` );
};

const contract = path.join( root, 'node_modules/@lightlysaltedhq/salt-contract' );
const fixture = fs.readFileSync( path.join( contract, 'fixtures/collection-showcase/grid-case-studies-filter-caption.json' ), 'utf8' );
const section = execFileSync( php, [ path.join( root, 'tests/contract-adapter/adapter.php' ) ], { input: fixture, encoding: 'utf8' } );
const css = fs.readFileSync( path.join( contract, 'styles/salt.css' ), 'utf8' );
const js = execFileSync( path.join( root, 'node_modules/.bin/esbuild' ), [ 'assets/src/js/sections/filter.js', '--bundle', '--format=iife', '--target=es2020' ], { cwd: root, encoding: 'utf8' } );
const html = `<!doctype html><html lang="en-GB"><head><meta charset="utf-8"><link rel="stylesheet" href="/salt.css"><script src="/filter.js" id="salt-section-filter-js" defer data-showing="Showing {n} projects" data-showing-one="Showing {n} project"></script></head><body><main id="main">${ section }</main></body></html>`;
const pixel = Buffer.from( 'R0lGODlhAQABAIAAAP///wAAACH5BAEAAAAALAAAAAABAAEAAAICRAEAOw==', 'base64' );

result( section.includes( 'data-filter="sectors"' ) && 4 === ( section.match( /<li data-terms=/g ) || [] ).length, 'the adapter draws the fixture with its filter on and four items' );

const browser = await chromium.launch();
const context = await browser.newContext( { viewport: { width: 1280, height: 800 } } );
// Count every history write, so replaceState is told from pushState.
await context.addInitScript( () => {
	window.saltHistory = { replace: 0, push: 0 };
	const replace = window.history.replaceState.bind( window.history );
	const push = window.history.pushState.bind( window.history );
	window.history.replaceState = ( ...args ) => {
		window.saltHistory.replace++;
		return replace( ...args );
	};
	window.history.pushState = ( ...args ) => {
		window.saltHistory.push++;
		return push( ...args );
	};
} );
const page = await context.newPage();
await page.route( '**/*', ( route ) => {
	const url = new URL( route.request().url() );
	if ( url.hostname === 'uploads.example' ) {
		return route.fulfill( { contentType: 'image/gif', body: pixel } );
	}
	if ( url.pathname === '/salt.css' ) {
		return route.fulfill( { contentType: 'text/css', body: css } );
	}
	if ( url.pathname === '/filter.js' ) {
		return route.fulfill( { contentType: 'text/javascript', body: js } );
	}
	return route.fulfill( { contentType: 'text/html', body: html } );
} );

const BLOCK = '.salt-block[data-filter]';
const state = () => page.$eval( BLOCK, ( block ) => ( {
	pressed: [ ...block.querySelectorAll( '.salt-filter__button' ) ].map( ( button ) => `${ button.dataset.term || 'all' }=${ button.getAttribute( 'aria-pressed' ) }` ).join( ' ' ),
	shown: [ ...block.querySelectorAll( '.salt-showcase > li' ) ].filter( ( li ) => ! li.hidden ).map( ( li ) => li.dataset.terms || '-' ).join( ' ' ),
	filtered: block.hasAttribute( 'data-filtered' ),
	status: block.querySelector( '[role="status"]' ).textContent,
	search: window.location.search,
	replace: window.saltHistory.replace,
	push: window.saltHistory.push,
	entries: window.history.length,
	// Only the showcase's own motion: a transition elsewhere on the page as it loads is not the filter's.
	animations: document.getAnimations().filter( ( animation ) => block.contains( animation.effect?.target ?? null ) && ( animation.pending || 'running' === animation.playState ) ).length,
} ) );
const load = async ( search = '' ) => {
	await page.mouse.move( 0, 0 );
	await page.goto( `http://salt.test/work/${ search }` );
	await page.waitForLoadState( 'load' );
	await page.mouse.move( 0, 0 );
};
const press = ( term ) => page.click( `${ BLOCK } .salt-filter__button[data-term="${ term }"]` );
const settled = () => page.waitForFunction( () => 0 === document.getAnimations().filter( ( a ) => 'running' === a.playState || 'pending' === a.playState ).length, null, { timeout: 3000 } );

// As drawn: All pressed, every item, no status.
await load();
const start = await state();
result( start.pressed === 'all=true education=false hospitality=false' && start.shown === 'education hospitality education -' && ! start.filtered && start.status === '' && start.animations === 0, 'with script, the page starts as drawn: All pressed, every item shown, no status, nothing moving', JSON.stringify( start ) );

// Choosing a term.
await press( 'education' );
const fading = await state();
result( fading.animations > 0 && fading.shown === 'education hospitality education -', 'choosing a term fades the list out before the items change', JSON.stringify( fading ) );
await settled();
const chosen = await state();
result( chosen.pressed === 'all=false education=true hospitality=false', 'choosing a term sets aria-pressed true on its button and false on the rest', chosen.pressed );
result( chosen.shown === 'education education', 'it hides each item whose data-terms lacks the term', chosen.shown );
result( chosen.filtered, 'it sets data-filtered on the root' );
result( chosen.status === 'Showing 2 projects', 'it writes the status from labels.filterShowing', chosen.status );
result( chosen.search === '?show=education' && chosen.replace === 1 && chosen.push === 0 && chosen.entries === start.entries, 'it writes ?show= with history.replaceState, adding no history entry', JSON.stringify( chosen ) );

// A choice made during the fade replaces it.
await press( 'hospitality' );
await press( '' );
await settled();
const replaced = await state();
result( replaced.pressed.startsWith( 'all=true' ) && replaced.shown === 'education hospitality education -' && replaced.search === '', 'a choice made during the fade replaces it', JSON.stringify( replaced ) );

// Choosing All.
await press( 'hospitality' );
await settled();
const one = await state();
result( one.status === 'Showing 1 project', 'one item shown is written with labels.filterShowingOne', one.status );
await press( '' );
await settled();
const all = await state();
result( all.pressed === 'all=true education=false hospitality=false' && all.shown === 'education hospitality education -', 'choosing All presses All and shows every item', JSON.stringify( all ) );
result( ! all.filtered, 'choosing All removes data-filtered' );
result( all.search === '' && all.push === 0 && all.entries === start.entries, 'choosing All removes ?show= with history.replaceState', JSON.stringify( all ) );
result( all.status === 'Showing 4 projects', 'choosing All writes the restored count', all.status );

// ?show= on load: at once, no motion, no status; an unknown term is All.
await load( '?show=hospitality' );
const shared = await state();
result( shared.pressed === 'all=false education=false hospitality=true' && shared.shown === 'hospitality' && shared.filtered, '?show= is read on load and applied as a choice would', JSON.stringify( shared ) );
result( shared.animations === 0 && shared.status === '' && shared.replace === 0, 'it is applied at once, with no motion, no status and no address write', JSON.stringify( shared ) );
await load( '?show=healthcare' );
const unknown = await state();
result( unknown.pressed.startsWith( 'all=true' ) && unknown.shown === 'education hospitality education -' && ! unknown.filtered, 'a ?show= naming no drawn term is read as All', JSON.stringify( unknown ) );

// Reduced motion: a cut.
await page.emulateMedia( { reducedMotion: 'reduce' } );
await load();
await press( 'education' );
const cut = await state();
result( cut.shown === 'education education' && cut.filtered && cut.status === 'Showing 2 projects' && cut.search === '?show=education', 'under reduced motion the choice is applied at once', JSON.stringify( cut ) );
result( cut.animations === 0, 'under reduced motion nothing fades, rises or transitions', String( cut.animations ) );
await press( '' );
const back = await state();
result( back.shown === 'education hospitality education -' && ! back.filtered && back.animations === 0, 'under reduced motion choosing All is a cut too', JSON.stringify( back ) );

await browser.close();
if ( failures > 0 ) {
	console.log( `${ failures } check(s) failed` );
	process.exit( 1 );
}
