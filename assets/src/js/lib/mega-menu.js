/**
 * Mega menus in the header bar (salt-contract markup/site-header.json, 3.2.0, ID-4466).
 *
 * app.js's disclosure stays the one open state (data-open on the item,
 * aria-expanded on its toggle); this adds, for every item with a submenu:
 *
 * - hover intent, for a mouse only, while the bar is shown, on a device
 *   with a fine pointer that hovers: 90ms to open, 150ms to swap from a
 *   panel hover opened, 250ms to close one after the pointer leaves. A
 *   panel opened by its toggle is never replaced or closed by hover, and
 *   pressing the toggle of a panel hover opened, or keyboard focus
 *   entering the panel, keeps it open;
 * - focus leaving the item, or Escape, closes its panel;
 *
 * and, for an item carrying data-mega:
 *
 * - as a cards panel opens, its item's inline offset from the header's
 *   inline start, written as --salt-mega-inline-start (chrome.css clamps it);
 * - the rows panel's preview: li.salt-nav__preview, appended the first time
 *   the panel opens, repeating the picture and label of the link last
 *   hovered by a mouse or focused.
 *
 * Which panel hover opened is this module's own state, never the markup's.
 */

export const OPEN_DELAY = 90;
export const SWAP_DELAY = 150;
export const CLOSE_DELAY = 250;

/** Each mounted item's setOpen(open), from app.js's disclosure. */
export const setters = new WeakMap();

/** The items whose panel hover opened. */
export const hoverOpened = new WeakSet();

const BAR = '(min-width: 48.01rem)';
const HOVER = '(hover: hover) and (pointer: fine)';

/**
 * Open one item's submenu, closing every other in its nav.
 *
 * @param {HTMLElement} nav  A .salt-nav.
 * @param {HTMLElement} item A .salt-nav__item.
 */
export const openOnly = (nav, item) => {
	nav.querySelectorAll('.salt-nav__item[data-open]').forEach((other) => {
		if (other !== item) {
			setters.get(other)?.(false);
		}
	});
	setters.get(item)?.(true);
};

/**
 * The cards panel's offset: the item's inline start from the header's.
 *
 * @param {HTMLElement} item A .salt-nav__item[data-mega=cards].
 */
const placeCards = (item) => {
	const header = item.closest('.salt-header');
	if (!header) {
		return;
	}
	const own = item.getBoundingClientRect();
	const box = header.getBoundingClientRect();
	const offset = getComputedStyle(header).direction === 'rtl' ? box.right - own.right : own.left - box.left;
	item.style.setProperty('--salt-mega-inline-start', `${Math.round(offset)}px`);
};

/**
 * Show a link's picture and label in the rows panel's preview.
 *
 * @param {HTMLElement} preview The li.salt-nav__preview.
 * @param {HTMLElement} link    A .salt-nav__sublink.
 */
const showInPreview = (preview, link) => {
	const source = link.querySelector('.salt-nav__media img');
	if (!source) {
		return;
	}
	const img = preview.querySelector('img');
	img.src = source.getAttribute('src') || '';
	for (const name of ['srcset', 'width', 'height']) {
		if (source.hasAttribute(name)) {
			img.setAttribute(name, source.getAttribute(name));
		} else {
			img.removeAttribute(name);
		}
	}
	preview.querySelector('.salt-nav__preview-caption').textContent = link.querySelector('.salt-nav__label')?.textContent || '';
};

/**
 * Append the rows panel's preview, once, when at least one link has a picture.
 *
 * @param {HTMLElement} item A .salt-nav__item[data-mega=rows].
 */
const addPreview = (item) => {
	const submenu = item.querySelector(':scope > .salt-nav__submenu');
	if (!submenu || submenu.querySelector(':scope > .salt-nav__preview')) {
		return;
	}
	const first = [...submenu.querySelectorAll('.salt-nav__sublink')].find((link) => link.querySelector('.salt-nav__media img'));
	if (!first) {
		return;
	}
	const preview = document.createElement('li');
	preview.className = 'salt-nav__preview';
	preview.setAttribute('aria-hidden', 'true');
	const img = document.createElement('img');
	img.alt = '';
	img.decoding = 'async';
	img.setAttribute('sizes', 'clamp(14rem, 40vw - 16rem, 17.5rem)');
	const caption = document.createElement('span');
	caption.className = 'salt-nav__preview-caption';
	preview.append(img, caption);
	showInPreview(preview, first);
	submenu.append(preview);

	submenu.querySelectorAll('.salt-nav__sublink').forEach((link) => {
		link.addEventListener('pointerenter', (event) => {
			if (event.pointerType === 'mouse') {
				showInPreview(preview, link);
			}
		});
		link.addEventListener('focus', () => showInPreview(preview, link));
	});
};

/**
 * What opening or closing a mega item's panel in the bar adds. Called by
 * app.js's setOpen for every item; does nothing for one without data-mega
 * or outside the bar.
 *
 * @param {HTMLElement} item A .salt-nav__item.
 * @param {boolean}     open Whether it is opening.
 */
export const onToggle = (item, open) => {
	if (!open) {
		hoverOpened.delete(item);
	}
	if (!item.hasAttribute('data-mega') || !item.closest('#site-navigation')) {
		return;
	}
	const layout = item.getAttribute('data-mega');
	if (layout === 'cards') {
		if (open) {
			placeCards(item);
		} else {
			item.style.removeProperty('--salt-mega-inline-start');
		}
	} else if (layout === 'rows' && open) {
		addPreview(item);
	}
};

/**
 * Mount hover, focus and Escape for every submenu on the bar's nav, dropdown
 * or mega menu, after app.js's disclosure has mounted (each item has its setter).
 *
 * @param {HTMLElement} nav The bar's .salt-nav (#site-navigation).
 */
export const mountMega = (nav) => {
	const items = [...nav.querySelectorAll('.salt-nav__item[data-enhanced]')];
	if (items.length === 0) {
		return;
	}
	const bar = window.matchMedia(BAR);
	const fine = window.matchMedia(HOVER);
	const openItem = () => nav.querySelector('.salt-nav__item[data-open]');
	let timer = 0;
	const later = (delay, run) => {
		clearTimeout(timer);
		timer = setTimeout(run, delay);
	};

	for (const item of items) {
		item.addEventListener('pointerenter', (event) => {
			if (event.pointerType !== 'mouse' || !bar.matches || !fine.matches) {
				return;
			}
			const open = openItem();
			if (open === item) {
				// Back over its own item or panel: no close.
				clearTimeout(timer);
				return;
			}
			if (open && !hoverOpened.has(open)) {
				return;
			}
			later(open ? SWAP_DELAY : OPEN_DELAY, () => {
				const current = openItem();
				if (current === item || (current && !hoverOpened.has(current))) {
					return;
				}
				openOnly(nav, item);
				hoverOpened.add(item);
			});
		});
		item.addEventListener('pointerleave', (event) => {
			if (event.pointerType !== 'mouse') {
				return;
			}
			const open = openItem();
			if (open && hoverOpened.has(open)) {
				later(CLOSE_DELAY, () => {
					if (hoverOpened.has(open)) {
						setters.get(open)?.(false);
					}
				});
			} else {
				clearTimeout(timer);
			}
		});
		// Keyboard focus entering a panel hover opened makes it the keyboard's, as pressing its
		// toggle does, so the pointer leaving never closes it under focus (WCAG 2.4.3). A mouse
		// press also focuses what it lands on (a link clicked to open in a new tab, the toggle
		// before its click), and leaves the panel the hover's: only :focus-visible counts.
		item.addEventListener('focusin', (event) => {
			const target = event.target instanceof Element ? event.target : null;
			if (hoverOpened.has(item) && target && target.closest('.salt-nav__submenu') && target.matches(':focus-visible')) {
				hoverOpened.delete(item);
				clearTimeout(timer);
			}
		});
		item.addEventListener('focusout', (event) => {
			const next = event.relatedTarget;
			// A click on the panel's own background moves focus to nothing; the pointer is still in it.
			if (!item.hasAttribute('data-open') || item.contains(next) || (next === null && item.matches(':hover'))) {
				return;
			}
			setters.get(item)?.(false);
		});
	}

	// Escape dismisses a panel hover opened even with focus elsewhere (WCAG 1.4.13).
	document.addEventListener('keydown', (event) => {
		const open = openItem();
		if (event.key === 'Escape' && open && hoverOpened.has(open) && !open.contains(document.activeElement)) {
			clearTimeout(timer);
			setters.get(open)?.(false);
		}
	});
	bar.addEventListener('change', () => {
		clearTimeout(timer);
		nav.querySelectorAll('.salt-nav__item[data-open]').forEach((item) => setters.get(item)?.(false));
	});
};

/**
 * Make the drawer's copy of the nav its own: the mega links' label and
 * description ids are renamed with the submenus' (app.js), so their
 * references follow; the preview and the cards offset stay in the bar, and
 * every picture takes the drawer's row tile (menu-rows).
 *
 * @param {HTMLElement} copy The drawer's .salt-nav.
 */
export const forDrawer = (copy) => {
	copy.querySelectorAll('.salt-nav__preview').forEach((preview) => preview.remove());
	copy.querySelectorAll('.salt-nav__item[data-mega]').forEach((item) => item.style.removeProperty('--salt-mega-inline-start'));
	for (const name of ['aria-labelledby', 'aria-describedby']) {
		copy.querySelectorAll(`[${name}^="site-header__submenu-"]`).forEach((link) => {
			link.setAttribute(name, link.getAttribute(name).replace('site-header__submenu-', 'site-header__drawer-submenu-'));
		});
	}
	copy.querySelectorAll('.salt-nav__item[data-mega] .salt-nav__media img').forEach((img) => img.setAttribute('sizes', '3.5rem'));
};
