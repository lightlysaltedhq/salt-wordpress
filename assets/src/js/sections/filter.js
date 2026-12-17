/**
 * The collection showcase's filter (salt-contract 3.2.0
 * markup/collection-showcase.json `script`, ID-4468).
 *
 * The server draws every case study, the group of buttons with All pressed
 * and an empty status; without this file the head's noscript style hides
 * the group and every card shows. This file is enqueued only where a
 * showcase draws a filter (salt_enqueue_collection_filter()).
 *
 * Choosing a term presses its button, hides each item whose data-terms
 * lacks it, sets data-filtered on the block, writes the status and keeps
 * the choice in ?show= (history.replaceState). All undoes each of those.
 * The swap fades the list out over 160ms, then the shown items in the
 * viewport rise in 35ms apart; under prefers-reduced-motion it is a cut.
 * The first read of ?show= is applied at once, with no motion and no
 * status. Animation is the Web Animations API (opacity and transform), so
 * no style attribute is written.
 *
 * The status wording is labels.filterShowing and labels.filterShowingOne,
 * on this script's tag (salt_collection_filter_script_labels()).
 */
(() => {
	'use strict';

	const FADE = 160;
	const STAGGER = 35;
	const RISE = 240;
	const PARAM = 'show';

	const labels = document.currentScript ? document.currentScript.dataset : {};
	const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');

	/**
	 * Whether an item carries a term.
	 *
	 * @param {HTMLElement} item li[data-terms].
	 * @param {string}      term A term's slug.
	 * @return {boolean} True when it does.
	 */
	const carries = (item, term) => (item.dataset.terms || '').split(' ').includes(term);

	/**
	 * Mount the filter on one showcase.
	 *
	 * @param {HTMLElement} block div.salt-block[data-filter].
	 */
	const mount = (block) => {
		const group = block.querySelector(':scope > .salt-filter');
		const status = block.querySelector(':scope > [role="status"]');
		const list = block.querySelector(':scope > .salt-showcase');
		if (!group || !list) {
			return;
		}
		const buttons = Array.from(group.querySelectorAll('.salt-filter__button'));
		const items = Array.from(list.children);
		const terms = buttons.map((button) => button.dataset.term || '').filter(Boolean);
		let running = null;

		/**
		 * Draw a choice: pressed buttons, hidden items and data-filtered.
		 *
		 * @param {string} term A drawn term's slug, or '' for All.
		 * @return {HTMLElement[]} The items shown.
		 */
		const apply = (term) => {
			buttons.forEach((button) => {
				button.setAttribute('aria-pressed', String((button.dataset.term || '') === term));
			});
			items.forEach((item) => {
				item.hidden = '' !== term && !carries(item, term);
			});
			block.toggleAttribute('data-filtered', '' !== term);
			return items.filter((item) => !item.hidden);
		};

		/**
		 * Keep the choice in the address, or take it out for All.
		 *
		 * @param {string} term A term's slug, or ''.
		 */
		const remember = (term) => {
			const url = new URL(window.location.href);
			if ('' === term) {
				url.searchParams.delete(PARAM);
			} else {
				url.searchParams.set(PARAM, term);
			}
			window.history.replaceState(window.history.state, '', url);
		};

		/**
		 * Say how many items are shown.
		 *
		 * @param {number} n The count.
		 */
		const say = (n) => {
			if (status) {
				status.textContent = ((1 === n ? labels.showingOne : labels.showing) || '').split('{n}').join(String(n));
			}
		};

		/**
		 * Raise the shown items in the viewport, one after another; the rest
		 * rise with the last of them.
		 *
		 * @param {HTMLElement[]} shown The items shown.
		 */
		const rise = (shown) => {
			const height = window.innerHeight;
			let step = 0;
			const delays = shown.map((item) => {
				const box = item.getBoundingClientRect();
				return box.bottom > 0 && box.top < height ? STAGGER * step++ : -1;
			});
			const last = Math.max(0, step - 1) * STAGGER;
			shown.forEach((item, i) => {
				item.animate(
					[ { opacity: 0, transform: 'translateY(0.75rem)' }, { opacity: 1, transform: 'none' } ],
					{ duration: RISE, delay: delays[i] < 0 ? last : delays[i], easing: 'ease-out', fill: 'backwards' },
				);
			});
		};

		/**
		 * Choose a term, as a click does.
		 *
		 * @param {string} term A term's slug, or ''.
		 */
		const choose = (term) => {
			if (running) {
				running.cancel();
				running = null;
			}
			remember(term);
			if (reduced.matches || 'function' !== typeof list.animate) {
				say(apply(term).length);
				return;
			}
			const fade = list.animate([ { opacity: 1 }, { opacity: 0 } ], { duration: FADE, easing: 'ease-in', fill: 'forwards' });
			running = fade;
			fade.onfinish = () => {
				if (running !== fade) {
					return;
				}
				running = null;
				const shown = apply(term);
				fade.cancel();
				rise(shown);
				say(shown.length);
			};
		};

		group.addEventListener('click', (event) => {
			const button = event.target instanceof Element ? event.target.closest('.salt-filter__button') : null;
			if (button && 'true' !== button.getAttribute('aria-pressed')) {
				choose(button.dataset.term || '');
			}
		});

		// A shared filtered link: applied at once, with no motion and no status.
		const asked = new URL(window.location.href).searchParams.get(PARAM) || '';
		if (terms.includes(asked)) {
			apply(asked);
			block.querySelectorAll('.salt-showcase__meta').forEach((meta) => meta.getAnimations().forEach((animation) => {
				if ('opacity' === animation.transitionProperty) {
					animation.finish();
				}
			}));
		}
	};

	document.querySelectorAll('.salt-block[data-filter]').forEach(mount);
})();
