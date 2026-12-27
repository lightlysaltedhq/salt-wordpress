// The mega menu's behaviour in Chromium (run by run.sh, and on its own with
// `node tests/real-acf/mega-menu.mjs`: it needs PHP and Playwright, not the site).
//
// The contract's runner cannot drive the header's script, so these are this
// build's acceptance checks (ID-4480; salt-contract markup/site-header.json,
// the keyboard and hover intent note): the header as the contract adapter
// draws it, with the served salt.css and app.js bundled from source, under
// Playwright's clock so each delay is read to the millisecond.
//
//  - hover intent, mouse only: 90ms to open, 150ms to swap from a panel hover
//    opened, 250ms to close after leaving; a panel opened by its toggle is
//    never replaced or closed by hover; pressing the toggle of a panel hover
//    opened keeps it open, as focus entering it does; a plain item opens as a
//    mega item does and a touch pointer opens nothing;
//  - Escape closes the panel and returns focus to its toggle; focus leaving
//    the item closes it; crossing the 48rem breakpoint closes it;
//  - the cards panel's --salt-mega-inline-start, written as it opens and
//    removed as it closes; the rows panel's preview, appended once, at sizes
//    14–17.5rem, following the link hovered or focused;
//  - the drawer's copy: its own ids and references, no preview, row tiles;
//  - reduced motion: no picture zoom on hover.
/* global document, getComputedStyle, PointerEvent */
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

const media = ( name ) => ( { url: `https://uploads.example/${ name }-{width}.jpg`, width: 1200, height: 800, alt: '' } );
const link = ( label, image ) => ( {
	label,
	href: `/${ label.toLowerCase().replace( / /g, '-' ) }/`,
	description: `${ label }, in one line.`,
	...( image ? { image } : {} ),
} );
const input = {
	chrome: 'site-header',
	context: { locale: 'en-GB', path: '/' },
	site: {
		name: 'Hollow Oak Garden Design',
		home: '/',
		themeToggle: true,
		labels: { navigation: 'Main', submenu: 'Show submenu', menu: 'Menu', closeMenu: 'Close menu', theme: 'Dark mode' },
		header: {
			sticky: true,
			menu: [
				{ label: 'Home', href: '/' },
				{ label: 'Services', href: '/services/', mega: true, children: [ link( 'Garden design', 'one' ), link( 'Planting plans', 'two' ) ] },
				{ label: 'Sectors', href: '/sectors/', mega: true, children: [ link( 'Schools' ), link( 'Hotels', 'three' ), link( 'Offices', 'four' ), link( 'Care homes' ), link( 'Parks', 'five' ) ] },
				{ label: 'About', href: '/about/', children: [ link( 'Our team' ), link( 'Awards' ) ] },
			],
		},
	},
	media: { one: media( 'one' ), two: media( 'two' ), three: media( 'three' ), four: media( 'four' ), five: media( 'five' ) },
};

const header = execFileSync( php, [ path.join( root, 'tests/contract-adapter/adapter.php' ) ], { input: JSON.stringify( input ), encoding: 'utf8' } );
const css = fs.readFileSync( path.join( root, 'node_modules/@lightlysaltedhq/salt-contract/styles/salt.css' ), 'utf8' );
const js = execFileSync( path.join( root, 'node_modules/.bin/esbuild' ), [ 'assets/src/js/app.js', '--bundle', '--format=iife', '--target=es2020' ], { cwd: root, encoding: 'utf8' } );
const data = JSON.stringify( { labels: input.site.labels, glyphs: { sun: '<span>Light</span>', moon: '<span>Dark</span>' } } );
const html = `<!doctype html><html lang="en-GB"><head><meta charset="utf-8"><link rel="stylesheet" href="/salt.css"></head><body>${ header }<main id="main"><a href="/elsewhere/" id="elsewhere">Elsewhere</a></main><script type="application/json" id="salt-chrome-data">${ data }</script><script src="/app.js"></script></body></html>`;
const pixel = Buffer.from( 'R0lGODlhAQABAIAAAP///wAAACH5BAEAAAAALAAAAAABAAEAAAICRAEAOw==', 'base64' );

const browser = await chromium.launch();
const page = await browser.newPage( { viewport: { width: 1280, height: 800 } } );
await page.route( '**/*', ( route ) => {
	const url = new URL( route.request().url() );
	if ( url.hostname === 'uploads.example' ) {
		return route.fulfill( { contentType: 'image/gif', body: pixel } );
	}
	if ( url.pathname === '/salt.css' ) {
		return route.fulfill( { contentType: 'text/css', body: css } );
	}
	if ( url.pathname === '/app.js' ) {
		return route.fulfill( { contentType: 'text/javascript', body: js } );
	}
	return route.fulfill( { contentType: 'text/html', body: html } );
} );

const item = ( n ) => `#site-navigation .salt-nav__list > .salt-nav__item:nth-child(${ n })`;
const SERVICES = item( 2 );
const SECTORS = item( 3 );
const ABOUT = item( 4 );
const isOpen = ( selector ) => page.$eval( selector, ( node ) => node.hasAttribute( 'data-open' ) && node.querySelector( ':scope > .salt-nav__toggle' ).getAttribute( 'aria-expanded' ) === 'true' );
const openItems = () => page.$$eval( '#site-navigation .salt-nav__item[data-open]', ( nodes ) => nodes.length );
const away = async () => {
	await page.mouse.move( 5, 700 );
};
const hover = async ( selector ) => {
	const box = await page.locator( `${ selector } > .salt-nav__link` ).boundingBox();
	await page.mouse.move( box.x + box.width / 2, box.y + box.height / 2 );
};
const reset = async () => {
	await page.clock.install( { time: new Date( '2026-12-15T12:00:00Z' ) } );
	await page.goto( 'http://salt.test/' );
	await page.waitForSelector( `${ SERVICES }[data-enhanced]` );
	// Frozen, so only runFor moves the timers, never the test's own round trips.
	await page.clock.pauseAt( new Date( '2026-12-15T12:00:01Z' ) );
	await away();
};

await reset();

// Hover intent: 90ms to open.
await hover( SERVICES );
await page.clock.runFor( 89 );
result( ! await isOpen( SERVICES ), 'resting on a mega item for 89ms opens nothing' );
await page.clock.runFor( 1 );
result( await isOpen( SERVICES ), 'resting on it for 90ms opens its panel through its toggle (data-open, aria-expanded)' );
const offset = await page.$eval( SERVICES, ( node ) => node.style.getPropertyValue( '--salt-mega-inline-start' ) );
result( /^-?\d+px$/.test( offset ), 'a cards panel opening writes its item\'s --salt-mega-inline-start', offset );

// Moving into the panel keeps it; 150ms to swap to a neighbour.
const card = await page.locator( `${ SERVICES } .salt-nav__sublink` ).first().boundingBox();
await page.mouse.move( card.x + 10, card.y + 10 );
await page.clock.runFor( 500 );
result( await isOpen( SERVICES ), 'the pointer in the panel keeps it open' );
await hover( SECTORS );
await page.clock.runFor( 149 );
result( await isOpen( SERVICES ) && ! await isOpen( SECTORS ), 'crossing a neighbour for 149ms keeps the panel hover opened' );
await page.clock.runFor( 1 );
result( await isOpen( SECTORS ) && ! await isOpen( SERVICES ), 'resting on a neighbour for 150ms swaps to its panel' );
result( '' === await page.$eval( SERVICES, ( node ) => node.style.getPropertyValue( '--salt-mega-inline-start' ) ), 'the cards panel closing removes its offset' );

// The rows panel's preview.
const preview = await page.$eval( SECTORS, ( node ) => {
	const li = node.querySelector( '.salt-nav__submenu > .salt-nav__preview:last-child' );
	return li && {
		hidden: li.getAttribute( 'aria-hidden' ),
		sizes: li.querySelector( 'img' ).getAttribute( 'sizes' ),
		alt: li.querySelector( 'img' ).getAttribute( 'alt' ),
		lazy: li.querySelector( 'img' ).getAttribute( 'loading' ),
		src: li.querySelector( 'img' ).getAttribute( 'src' ),
		caption: li.querySelector( '.salt-nav__preview-caption' ).textContent,
		count: node.querySelectorAll( '.salt-nav__preview' ).length,
	};
} );
result( preview?.hidden === 'true' && preview.sizes === 'clamp(14rem, 40vw - 16rem, 17.5rem)' && preview.alt === '' && preview.lazy === null && preview.count === 1, 'a rows panel appends one preview, aria-hidden, alt empty, not lazy, with the responsive preview size', JSON.stringify( preview ) );
result( preview?.caption === 'Hotels' && preview.src.includes( '/three-' ), 'the preview starts with the first link that has a picture', JSON.stringify( preview ) );
const rowLayout = await page.$eval( SECTORS, ( node ) => {
	const links = node.querySelectorAll( '.salt-nav__submenu > .salt-nav__subitem' );
	const first = links[ 0 ].getBoundingClientRect();
	const third = links[ 2 ].getBoundingClientRect();
	return {
		verticalGap: third.top - first.bottom,
		previewWidth: node.querySelector( '.salt-nav__preview' ).getBoundingClientRect().width,
	};
} );
result( Math.abs( rowLayout.verticalGap - 24 ) <= 2, 'desktop rows keep a 1.5rem vertical gap within 2px', JSON.stringify( rowLayout ) );
result( Math.abs( rowLayout.previewWidth - 256 ) <= 2, 'the preview is 16rem at a 1280px viewport', JSON.stringify( rowLayout ) );
const offices = await page.locator( `${ SECTORS } .salt-nav__sublink` ).nth( 2 ).boundingBox();
await page.mouse.move( offices.x + 5, offices.y + 5 );
result( 'Offices' === await page.$eval( `${ SECTORS } .salt-nav__preview-caption`, ( node ) => node.textContent ), 'the preview follows the link a mouse hovers' );

// 250ms to close after leaving.
await away();
await page.clock.runFor( 249 );
result( await isOpen( SECTORS ), 'leaving for 249ms keeps the panel hover opened' );
await page.clock.runFor( 1 );
result( ! await isOpen( SECTORS ), 'leaving for 250ms closes it' );

// The preview follows focus too (focus in the panel makes it the keyboard's, so it is opened by its toggle here).
await page.click( `${ SECTORS } .salt-nav__toggle` );
await away();
result( 1 === await page.$$eval( `${ SECTORS } .salt-nav__preview`, ( nodes ) => nodes.length ), 'opening the rows panel again adds no second preview' );
await page.focus( `${ SECTORS } .salt-nav__sublink >> nth=4` );
result( 'Parks' === await page.$eval( `${ SECTORS } .salt-nav__preview-caption`, ( node ) => node.textContent ), 'the preview follows the link focused' );
await page.keyboard.press( 'Escape' );

// A plain item opens on hover with the same delays (contract 4.1.0), and a touch pointer opens nothing.
await hover( ABOUT );
await page.clock.runFor( 89 );
result( 0 === await openItems(), 'resting on an item that is not a mega menu for 89ms opens nothing' );
await page.clock.runFor( 1 );
result( await isOpen( ABOUT ), 'resting on it for 90ms opens its submenu' );
await away();
await page.clock.runFor( 249 );
result( await isOpen( ABOUT ), 'leaving for 249ms keeps it open' );
await page.clock.runFor( 1 );
result( 0 === await openItems(), 'leaving for 250ms closes it' );
await page.focus( '#elsewhere' );
await hover( ABOUT );
await page.clock.runFor( 90 );
result( await isOpen( ABOUT ), 'hover opens an ordinary menu with focus elsewhere' );
await page.keyboard.press( 'Escape' );
result( ! await isOpen( ABOUT ) && await page.evaluate( () => document.activeElement.id === 'elsewhere' ), 'Escape dismisses it without taking focus' );
await away();
await page.$eval( SERVICES, ( node ) => node.dispatchEvent( new PointerEvent( 'pointerenter', { pointerType: 'touch' } ) ) );
await page.clock.runFor( 1000 );
result( 0 === await openItems(), 'a touch pointer resting on a mega item opens nothing' );

// A panel opened by its toggle is never replaced or closed by hover.
await page.click( `${ SERVICES } .salt-nav__toggle` );
await hover( SECTORS );
await page.clock.runFor( 1000 );
await away();
await page.clock.runFor( 1000 );
result( await isOpen( SERVICES ) && ! await isOpen( SECTORS ), 'hover neither replaces nor closes a panel opened by its toggle' );

// Escape returns focus to the toggle.
await page.focus( `${ SERVICES } .salt-nav__sublink >> nth=1` );
await page.keyboard.press( 'Escape' );
result( ! await isOpen( SERVICES ) && await page.$eval( `${ SERVICES } .salt-nav__toggle`, ( node ) => node === document.activeElement ), 'Escape closes the panel and returns focus to its toggle' );

// Focus entering a panel hover opened makes it the keyboard's, so leaving does not close it (WCAG 2.4.3).
await page.focus( `${ item( 1 ) } > .salt-nav__link` );
await hover( SERVICES );
await page.clock.runFor( 90 );
await page.keyboard.press( 'Tab' );
await page.keyboard.press( 'Tab' );
await page.keyboard.press( 'Tab' );
const tabbed = await page.$eval( SERVICES, ( node ) => node.querySelector( '.salt-nav__sublink' ) === document.activeElement );
await away();
await page.clock.runFor( 1000 );
result( tabbed && await isOpen( SERVICES ), 'a panel hover opened stays open when the pointer leaves after Tab moved focus into it' );
// Checked as shown too: a hidden panel's link can stay activeElement until the browser's next rendering update moves focus to the body.
result( await page.$eval( SERVICES, ( node ) => node.querySelector( '.salt-nav__sublink' ) === document.activeElement && document.activeElement.checkVisibility() ), 'and focus stays on its link, shown, never falling to the body' );
await page.keyboard.press( 'Escape' );
await page.focus( '#elsewhere' );

// A mouse click in a panel hover opened focuses its link but is not the keyboard's: leaving still closes it.
await page.focus( '#elsewhere' );
await hover( SERVICES );
await page.clock.runFor( 90 );
await page.click( `${ SERVICES } .salt-nav__sublink >> nth=1`, { modifiers: [ 'ControlOrMeta' ] } );
const clicked = await page.$eval( SERVICES, ( node ) => node.querySelectorAll( '.salt-nav__sublink' )[ 1 ] === document.activeElement );
await away();
await page.clock.runFor( 249 );
const held = await isOpen( SERVICES );
await page.clock.runFor( 1 );
result( clicked && held && ! await isOpen( SERVICES ), 'a modifier-click on a link in a panel hover opened leaves it hover opened: leaving for 250ms closes it', JSON.stringify( { clicked, held } ) );
await page.focus( '#elsewhere' );

// Pressing the toggle of a panel hover opened keeps it open, then as the toggle's.
await hover( SECTORS );
await page.clock.runFor( 90 );
await page.click( `${ SECTORS } .salt-nav__toggle` );
result( await isOpen( SECTORS ), 'pressing the toggle of a panel hover opened keeps it open' );
await away();
await page.clock.runFor( 1000 );
result( await isOpen( SECTORS ), 'that panel is then the toggle\'s, so leaving does not close it' );

// Focus leaving the item closes its panel; the keyboard opens through the toggle.
await page.focus( `${ SECTORS } .salt-nav__sublink >> nth=0` );
await page.focus( '#elsewhere' );
result( ! await isOpen( SECTORS ), 'focus leaving the item closes its panel' );
await page.focus( `${ SERVICES } .salt-nav__toggle` );
await page.keyboard.press( 'Enter' );
result( await isOpen( SERVICES ), 'Enter on the toggle opens the panel' );
await page.keyboard.press( 'Tab' );
result( await page.$eval( SERVICES, ( node ) => node.querySelector( '.salt-nav__sublink' ) === document.activeElement ), 'Tab moves to the first link: picture, label and description are one stop' );

// Crossing the breakpoint closes any open panel.
// The media query's change event waits on the browser's rendering, so the clock runs again here.
await page.clock.resume();
await page.setViewportSize( { width: 700, height: 800 } );
await page.waitForFunction( () => ! document.querySelector( '#site-navigation .salt-nav__item[data-open]' ), null, { timeout: 2000 } ).catch( () => {} );
result( 0 === await openItems(), 'crossing 48rem closes the open panel' );

// The drawer's copy.
await page.click( '.salt-header__burger' );
const drawer = await page.$eval( '.salt-drawer', ( dialog ) => {
	const ids = [ ...document.querySelectorAll( '[id]' ) ].map( ( node ) => node.id );
	const links = [ ...dialog.querySelectorAll( '.salt-nav__item[data-mega] .salt-nav__sublink' ) ];
	return {
		links: links.length,
		named: links.every( ( node ) => node.getAttribute( 'aria-labelledby' ).startsWith( 'site-header__drawer-submenu-' ) && dialog.querySelector( `#${ node.getAttribute( 'aria-labelledby' ) }` ) && ( ! node.hasAttribute( 'aria-describedby' ) || dialog.querySelector( `#${ node.getAttribute( 'aria-describedby' ) }` ) ) ),
		unique: ids.length === new Set( ids ).size,
		previews: dialog.querySelectorAll( '.salt-nav__preview' ).length,
		sizes: [ ...new Set( [ ...dialog.querySelectorAll( '.salt-nav__media img' ) ].map( ( img ) => img.getAttribute( 'sizes' ) ) ) ],
	};
} );
result( drawer.links === 7 && drawer.named && drawer.unique, 'the drawer\'s mega links name their own label and description, and no id is on the page twice', JSON.stringify( drawer ) );
result( drawer.previews === 0 && drawer.sizes.join() === '3.5rem', 'the drawer draws no preview and every picture at the row tile', JSON.stringify( drawer ) );

// Reduced motion: no zoom.
await page.keyboard.press( 'Escape' );
await page.setViewportSize( { width: 1280, height: 800 } );
const zoom = async () => {
	await page.click( `${ SERVICES } .salt-nav__toggle` );
	// Wait for the submenu's drop before aiming at the picture.
	await page.locator( `${ SERVICES } .salt-nav__media img` ).first().hover();
	// The transition runs on the browser's own clock, not the page's timers.
	await new Promise( ( resolve ) => setTimeout( resolve, 600 ) );
	const transform = await page.$eval( `${ SERVICES } .salt-nav__media img`, ( img ) => getComputedStyle( img ).transform );
	await page.click( `${ SERVICES } .salt-nav__toggle` );
	return transform;
};
const moving = await zoom();
await page.emulateMedia( { reducedMotion: 'reduce' } );
const still = await zoom();
result( moving.startsWith( 'matrix(1.04' ) && still === 'none', 'the picture zooms on hover only without reduced motion', `${ moving } / ${ still }` );

// A fresh page with room to scroll. Observe the resting geometry, not a timer or class.
await page.goto( 'http://salt.test/' );
await page.addStyleTag( { content: 'main { min-height: 4000px }' } );
const bar = page.locator( '.salt-header' );
const visible = () => bar.evaluate( ( el ) => el.getBoundingClientRect().top === 0 );
const scroll = async ( y ) => {
	await page.evaluate( ( top ) => globalThis.scrollTo( { top, behavior: 'instant' } ), y );
	await page.waitForFunction( ( top ) => globalThis.scrollY === top, y );
	await page.evaluate( () => new Promise( ( done ) => globalThis.requestAnimationFrame( () => globalThis.requestAnimationFrame( done ) ) ) );
};
await scroll( 240 );
result( await visible(), 'reduced motion keeps the sticky header visible' );
await page.emulateMedia( { reducedMotion: 'no-preference' } );
await page.locator( '.salt-theme-toggle' ).click();
await scroll( 480 );
await page.waitForFunction( () => document.querySelector( '.salt-header' ).getBoundingClientRect().bottom <= 0, null, { timeout: 2000 } );
result( await page.evaluate( () => document.documentElement.dataset.theme === 'dark' && getComputedStyle( document.documentElement ).getPropertyValue( '--header-height' ) === '0px' ), 'a dark mode click does not pin the header or reserve hidden space' );
await scroll( 470 );
await page.waitForFunction( () => document.querySelector( '.salt-header' ).getBoundingClientRect().top === 0 );
await scroll( 485 );
result( await visible() && await bar.evaluate( ( el ) => getComputedStyle( el ).transitionDuration === '0.3s' ), 'upward scroll reveals the header and 15px down does not hide it again' );
await scroll( 486 );
result( await bar.evaluate( ( el ) => el.style.translate !== '' ), '16px down starts the slide' );
await page.keyboard.press( 'Shift+Tab' );
result( await visible() && await bar.evaluate( ( el ) => el.contains( document.activeElement ) ), 'Tab reveals immediately before moving focus' );
await scroll( 720 );
result( await visible(), 'keyboard focus keeps the header visible' );
await page.click( `${ SERVICES } .salt-nav__toggle` );
await scroll( 960 );
result( await isOpen( SERVICES ) && await visible(), 'open navigation keeps the header visible after a click' );
await page.keyboard.press( 'Escape' );
// Off the menu, or resting there opens it again and holds the header.
await away();
await page.evaluate( () => document.activeElement.blur() );
await scroll( 1200 );
await page.waitForFunction( () => document.querySelector( '.salt-header' ).getBoundingClientRect().bottom <= 0 );
await scroll( 1190 );
const slide = await bar.evaluate( ( el ) => {
	const before = el.getBoundingClientRect().top;
	document.body.dispatchEvent( new globalThis.KeyboardEvent( 'keydown', { key: 'Tab', bubbles: true } ) );
	return { before, after: el.getBoundingClientRect().top };
} );
result( slide.before < 0 && slide.after === 0, 'Tab finishes a return slide at once, so the page does not jump', JSON.stringify( slide ) );
await bar.evaluate( ( el ) => el.removeAttribute( 'data-sticky' ) );
await scroll( 1400 );
result( await bar.evaluate( ( el ) => el.style.translate === '' ), 'a header without data-sticky never slides' );

await browser.close();
if ( failures > 0 ) {
	console.log( `${ failures } check(s) failed` );
	process.exit( 1 );
}
