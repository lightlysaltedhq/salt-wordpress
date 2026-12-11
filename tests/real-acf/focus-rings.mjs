// The focus rings in Chromium (HARNESS ONLY, run by run.sh): the three
// controls the contract's stylesheet (salt.css) gave no focus ring before
// 3.1.0 (WCAG 2.4.7), read on the pages the theme serves.
//
// On a page php/focus-rings-pages.php seeds, at 320px and 1280px, each of
//  - a team member's icon-only social links (.salt-showcase__social-link),
//  - the footer's display preferences summary
//    (.salt-display-preferences__summary), and
//  - its buttons (.salt-display-preferences__controls button)
// is focused from the keyboard's state, so it matches :focus-visible, and
// draws the contract's ring: its outline and box shadow compute as the
// contract's flat-tone rule declares them (the same declarations, computed
// on a probe inside the control, so with the control's own inks), and the
// browser draws them: the pixels round the control change when the ring
// alone is taken away. The card's contact link, which 3.0.0 already
// ringed, is read the same way as a reference.
// And the control: with the three controls taken out of the contract's
// focus-ring rules in the served stylesheet (which is 3.0.0's stylesheet),
// none of them draws the contract's ring, and the reference still does, so
// the checks above read those rules and fail when the ring is lost.
//
// With SALT_HARNESS_SCREENSHOTS set to a directory, it saves each focused
// control there (focus-rings-<control>-<width>.png).
/* global document, getComputedStyle, window */
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { chromium } from 'playwright';

const php = process.env.SALT_HARNESS_PHP_BIN;
const shots = process.env.SALT_HARNESS_SCREENSHOTS ?? '';
const site = ( mode ) => execFileSync( php, [ new URL( './php/focus-rings-pages.php', import.meta.url ).pathname, mode ], { encoding: 'utf8' } ).trim();
let failures = 0;
const result = ( ok, check, detail = '' ) => {
	failures += ok ? 0 : 1;
	console.log( `${ ok ? 'PASS' : 'FAIL' } ${ check }${ detail ? `: ${ detail }` : '' }` );
};

// What the control is => [ its selector, the fewest the seeded page shows, whether 3.1.0 repaired it ].
const CONTROLS = {
	'a team member\'s social link': [ '.salt-showcase__social-link', 2, true ],
	'the display preferences summary': [ '.salt-display-preferences__summary', 1, true ],
	'a display preferences button': [ '.salt-display-preferences__controls button', 4, true ],
	'a team member\'s contact link (reference)': [ '.salt-showcase__contact-link', 1, false ],
};

// The contract's flat-tone focus ring (styles/primitives.css), as declared.
const RING = {
	outline: 'var(--focus-ring-width) solid var(--color-focus)',
	outlineOffset: 'var(--focus-ring-offset)',
	boxShadow: '0 0 0 calc(var(--focus-ring-offset) + var(--focus-ring-width) + 2px) var(--salt-section-ink, var(--color-ink))',
};

// The control: the served stylesheet with the three repaired controls taken
// out of the contract's focus-ring rules, and nothing else changed.
const REPAIRED = /\.salt-showcase__social-link(?::focus-visible)?,|\.salt-display-preferences__summary(?::focus-visible)?,|\.salt-display-preferences__controls :where\(button\)(?::focus-visible)?,/g;
const withoutRepair = ( css ) => css.replace( /([^{}]+)\{([^{}]*)\}/g, ( rule, selector, body ) => ( body.includes( 'outline:var(--focus-ring-width)' ) ? `${ selector.replace( REPAIRED, '' ) }{${ body }}` : rule ) );

// Focus the nth shown control matching the selector and read it: whether it
// is focused and matches :focus-visible, its ring as computed, the contract's
// ring computed with its inks, and the area round it.
const focusAndRead = ( [ selector, n, ring ] ) => {
	const e = [ ...document.querySelectorAll( selector ) ].filter( ( c ) => c.checkVisibility() )[ n ];
	e.scrollIntoView( { block: 'center' } );
	e.focus();
	const pick = ( s ) => ( { outlineStyle: s.outlineStyle, outlineWidth: s.outlineWidth, outlineColor: s.outlineColor, outlineOffset: s.outlineOffset, boxShadow: s.boxShadow } );
	const probe = document.createElement( 'span' );
	probe.style.setProperty( 'outline', ring.outline );
	probe.style.setProperty( 'outline-offset', ring.outlineOffset );
	probe.style.setProperty( 'box-shadow', ring.boxShadow );
	e.append( probe );
	const expected = pick( getComputedStyle( probe ) );
	probe.remove();
	const r = e.getBoundingClientRect();
	const pad = 16;
	return {
		text: ( e.getAttribute( 'aria-label' ) || e.textContent.trim() || e.querySelector( '[aria-label]' )?.getAttribute( 'aria-label' ) || '' ).replace( /\s+/g, ' ' ).slice( 0, 30 ),
		focused: document.activeElement === e && e.matches( ':focus-visible' ),
		ring: pick( getComputedStyle( e ) ),
		expected,
		clip: { x: Math.max( 0, Math.floor( r.left + window.scrollX ) - pad ), y: Math.max( 0, Math.floor( r.top + window.scrollY ) - pad ), width: Math.ceil( r.width ) + 2 * pad, height: Math.ceil( r.height ) + 2 * pad },
	};
};
const setRing = ( [ selector, n, off ] ) => {
	const e = [ ...document.querySelectorAll( selector ) ].filter( ( c ) => c.checkVisibility() )[ n ];
	for ( const p of [ 'outline-style', 'box-shadow' ] ) {
		if ( off ) {
			e.style.setProperty( p, 'none', 'important' );
		} else {
			e.style.removeProperty( p );
		}
	}
};

const pages = JSON.parse( site( 'seed' ) );
const browser = await chromium.launch();
try {
	// The page at one width: each control focused, read, and drawn or not.
	const view = async ( width, { withoutRule = false } = {} ) => {
		const context = await browser.newContext( { viewport: { width, height: 900 } } );
		let rewritten = 0;
		if ( withoutRule ) {
			await context.route( '**/assets/dist/salt.*/salt.css', async ( route ) => {
				const served = await route.fetch();
				const css = await served.text();
				const body = withoutRepair( css );
				rewritten += body === css ? 0 : 1;
				await route.fulfill( { response: served, body } );
			} );
		}
		const page = await context.newPage();
		const response = await page.goto( pages.team, { waitUntil: 'networkidle' } );
		// Script shows the widget; its buttons are inside the closed disclosure.
		await page.locator( '.salt-display-preferences:not([hidden])' ).waitFor( { timeout: 10000 } ).catch( () => {} );
		await page.evaluate( () => document.querySelector( '.salt-display-preferences__panel' )?.setAttribute( 'open', '' ) );
		// A key press puts the page in keyboard modality, so focus() matches :focus-visible.
		await page.keyboard.press( 'Shift' );
		const seen = { status: response.status(), rewritten: 0, kinds: {} };
		for ( const [ what, [ selector, fewest, repaired ] ] of Object.entries( CONTROLS ) ) {
			const count = await page.evaluate( ( s ) => [ ...document.querySelectorAll( s ) ].filter( ( c ) => c.checkVisibility() ).length, selector );
			const controls = [];
			for ( let i = 0; i < count; i++ ) {
				const control = await page.evaluate( focusAndRead, [ selector, i, RING ] );
				const ringed = await page.screenshot( { clip: control.clip, fullPage: true } );
				if ( shots && ! withoutRule && 0 === i ) {
					fs.mkdirSync( shots, { recursive: true } );
					fs.writeFileSync( path.join( shots, `focus-rings-${ selector.replace( /[^a-z]+/g, '-' ).replace( /^-|-$/g, '' ) }-${ width }.png` ), ringed );
				}
				await page.evaluate( setRing, [ selector, i, true ] );
				const bare = await page.screenshot( { clip: control.clip, fullPage: true } );
				await page.evaluate( setRing, [ selector, i, false ] );
				control.drawn = ! ringed.equals( bare );
				control.contract = control.focused && 'solid' === control.ring.outlineStyle && 'none' !== control.ring.boxShadow && Object.keys( control.ring ).every( ( k ) => control.ring[ k ] === control.expected[ k ] );
				controls.push( control );
			}
			seen.kinds[ what ] = { fewest, repaired, controls };
		}
		await context.close();
		seen.rewritten = rewritten;
		return seen;
	};
	const told = ( controls ) => controls.map( ( c ) => `"${ c.text }" ${ c.focused ? 'focus-visible' : 'NOT focus-visible' }, outline ${ c.ring.outlineStyle } ${ c.ring.outlineWidth } ${ c.ring.outlineColor } offset ${ c.ring.outlineOffset }, shadow ${ c.ring.boxShadow }${ c.contract ? '' : ` (contract: outline ${ c.expected.outlineWidth } ${ c.expected.outlineColor } offset ${ c.expected.outlineOffset }, shadow ${ c.expected.boxShadow })` }${ c.drawn ? ', drawn' : ', not drawn' }` ).join( '; ' ) || 'no such control shown on the page';

	for ( const width of [ 320, 1280 ] ) {
		const seen = await view( width );
		result( 200 === seen.status, `${ width }px: the team page answers 200`, `${ pages.team.replace( process.env.SALT_HARNESS_URL, '' ) } answered ${ seen.status }` );
		for ( const [ what, { fewest, controls } ] of Object.entries( seen.kinds ) ) {
			result(
				controls.length >= fewest && controls.every( ( c ) => c.contract && c.drawn ),
				`${ width }px ${ what }: focused from the keyboard, it draws the contract's focus ring`,
				`${ controls.length } of at least ${ fewest }: ${ told( controls ) }`
			);
		}
	}

	// The control: the same reading with the three repaired controls out of the rules.
	const seen = await view( 1280, { withoutRule: true } );
	const kinds = Object.entries( seen.kinds );
	const lost = kinds.filter( ( [ , k ] ) => k.repaired && k.controls.length >= k.fewest && k.controls.every( ( c ) => ! c.contract ) );
	const kept = kinds.filter( ( [ , k ] ) => ! k.repaired && k.controls.length >= k.fewest && k.controls.every( ( c ) => c.contract && c.drawn ) );
	result(
		1 === seen.rewritten && lost.length === kinds.filter( ( [ , k ] ) => k.repaired ).length && kept.length === kinds.filter( ( [ , k ] ) => ! k.repaired ).length,
		'control: without the three in the contract\'s focus-ring rules, none draws the contract\'s ring, and the reference still does',
		`stylesheet rewritten ${ seen.rewritten } time(s); ${ kinds.map( ( [ what, k ] ) => `${ what }: ${ told( k.controls ) }` ).join( ' | ' ) }`
	);
} finally {
	await browser.close();
	site( 'restore' );
}
process.exit( failures ? 1 : 0 );
