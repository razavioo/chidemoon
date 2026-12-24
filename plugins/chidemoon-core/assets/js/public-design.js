(function () {
	'use strict';

	// Elementor Pro also observes the menu toggle. Measure on layout changes
	// in WebViews without a native observer.
	if (typeof window.ResizeObserver !== 'function') {
		window.ResizeObserver = class {
			constructor(callback) {
				this.targets = new Set();
				this.measure = () => {
					if (this.targets.size) callback(Array.from(this.targets, target => ({
						target, contentRect: target.getBoundingClientRect()
					})), this);
				};
			}
			observe(target) {
				if (!this.targets.size) {
					window.addEventListener('resize', this.measure);
					requestAnimationFrame(this.measure);
				}
				this.targets.add(target);
			}
			unobserve(target) {
				this.targets.delete(target);
				if (!this.targets.size) this.disconnect();
			}
			disconnect() {
				this.targets.clear();
				window.removeEventListener('resize', this.measure);
			}
		};
	}

	function setupCommentToggle() {
		const related = document.querySelector('.single-chidemoon_look .ch-look-related');
		const comments = document.querySelector('#comments.comments-area');
		if (related && comments) related.before(comments);

		const form = document.querySelector('#respond #commentform');
		const title = document.querySelector('#respond #reply-title');
		if (!form || !title || !form.querySelector('#ch-phone')) return;

		const toggle = document.createElement('button');
		toggle.type = 'button';
		toggle.className = 'ch-comment-toggle';
		toggle.textContent = title.firstChild.textContent.trim();
		toggle.setAttribute('aria-controls', form.id);
		title.before(toggle);
		const expand = open => {
			form.hidden = !open;
			toggle.setAttribute('aria-expanded', String(open));
		};
		const syncReply = () => {
			const replying = Number(form.elements.comment_parent?.value) > 0;
			toggle.hidden = replying;
			title.hidden = !replying;
			if (replying) expand(true);
		};
		toggle.addEventListener('click', () => expand(form.hidden));
		document.addEventListener('click', event => {
			if (event.target.closest('.comment-reply-link, #cancel-comment-reply-link')) {
				expand(true);
				requestAnimationFrame(syncReply);
			}
		}, true);
		expand(['#comment', '#commentform', '#respond'].includes(location.hash) || !!form.elements.comment.value);
		syncReply();
	}
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', setupCommentToggle);
	else setupCommentToggle();

	// iOS WebKit can start a page pinch despite the CSS touch-action rule.
	const cancelPagePinch = event => {
		if (event.cancelable && (!event.touches || event.touches.length > 1)) {
			event.preventDefault();
		}
	};
	for (const type of ['touchstart', 'touchmove', 'gesturestart', 'gesturechange']) {
		document.addEventListener(type, cancelPagePinch, { capture: true, passive: false });
	}

	const horizontalRows = [
		'.ch-look-more .ch-look-grid',
		'.ch-home-look-strip', '.ch-home-room-tabs', '.ch-recommendation-row', '.ch-look-rail',
		'.ch-home-products-row .elementor-loop-container',
		'.ch-home-magazine-row .elementor-loop-container',
		'.ch-look-shopping :is(.elementor-loop-container, ul.products)',
		'.ch-product-section-nav', '.chidemoon-comparison-table-wrap'
	].join(', ');

	function enhanceHorizontalRows() {
		const initialized = new WeakSet();
		const setup = row => {
			if (initialized.has(row)) return;
			initialized.add(row);
			const controls = document.createElement('div');
			controls.className = 'ch-horizontal-controls';
			controls.hidden = true;
			const homeRow = row.closest('body.home .ch-main');
			const rtl = () => getComputedStyle(row).direction === 'rtl';
			const makeButton = (direction, label) => {
				const button = document.createElement('button');
				button.type = 'button';
				button.setAttribute('aria-label', label);
				if (homeRow) {
					button.textContent = label;
				} else {
					const icon = document.createElement('span');
					icon.setAttribute('aria-hidden', 'true');
					button.append(icon);
				}
				button.addEventListener('click', () => {
					row.scrollBy({
						left: direction * (rtl() ? -1 : 1) * row.clientWidth * 0.85,
						behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth'
					});
				});
				controls.append(button);
				return button;
			};
			const previous = makeButton(-1, 'قبلی');
			const next = makeButton(1, 'بعدی');
			const isTabRow = row.matches('.ch-home-room-tabs, .ch-product-section-nav, [role="tablist"]');
			if (!isTabRow && !row.matches('.ch-look-rail')) row.before(controls);
			let drag;
			let suppressClick = false;
			row.addEventListener('pointerdown', event => {
				suppressClick = false;
				if (event.pointerType !== 'mouse' || event.button !== 0 ||
					row.scrollWidth <= row.clientWidth || event.target.closest('button, input, select, textarea')) return;
				drag = { id: event.pointerId, x: event.clientX, start: row.scrollLeft };
			});
			row.addEventListener('pointermove', event => {
				if (!drag || drag.id !== event.pointerId) return;
				const distance = event.clientX - drag.x;
				if (!suppressClick && Math.abs(distance) < 6) return;
				if (!suppressClick) {
					suppressClick = true;
					row.setPointerCapture(event.pointerId);
					row.classList.add('ch-horizontal-dragging');
				}
				row.scrollLeft = drag.start - distance;
				event.preventDefault();
			});
			const endDrag = () => {
				drag = undefined;
				row.classList.remove('ch-horizontal-dragging');
			};
			row.addEventListener('pointerup', endDrag);
			row.addEventListener('pointercancel', endDrag);
			row.addEventListener('pointerleave', () => {
				if (!suppressClick) endDrag();
			});
			row.addEventListener('dragstart', event => {
				if (drag) event.preventDefault();
			});
			row.addEventListener('click', event => {
				if (!suppressClick || !event.detail) return;
				suppressClick = false;
				event.preventDefault();
				event.stopImmediatePropagation();
			}, true);
			const update = () => {
				const position = Math.abs(row.scrollLeft);
				const max = row.scrollWidth - row.clientWidth;
				if (row.closest('.ch-look-shopping')) row.tabIndex = max > 1 ? 0 : -1;
				controls.hidden = max <= 1 || !row.clientWidth;
				row.classList.toggle('ch-horizontal-draggable', max > 1);
				controls.style.setProperty('--ch-row-center', row.offsetHeight / 2 + 'px');
				previous.hidden = position <= 1;
				next.hidden = position >= max - 1;
				controls.dir = rtl() ? 'rtl' : 'ltr';
				if (isTabRow) {
					row.classList.toggle('ch-tab-more-start', position > 1);
					row.classList.toggle('ch-tab-more-end', position < max - 1);
				}
			};
			row.addEventListener('scroll', update, { passive: true });
			new ResizeObserver(update).observe(row);
			new MutationObserver(update).observe(row, { childList: true, subtree: true });
			update();
		};
		document.querySelectorAll(horizontalRows).forEach(setup);
		new MutationObserver(records => {
			for (const record of records) {
				for (const node of record.removedNodes) {
					if (node instanceof Element && initialized.has(node)) {
						const controls = record.previousSibling;
						if (controls?.classList?.contains('ch-horizontal-controls')) controls.remove();
					}
				}
				for (const node of record.addedNodes) {
					if (!(node instanceof Element)) continue;
					if (node.matches(horizontalRows)) setup(node);
					node.querySelectorAll(horizontalRows).forEach(setup);
				}
			}
		}).observe(document.body, { childList: true, subtree: true });
	}

	function showProductSkeleton(widget, append = false) {
		const grid = widget?.querySelector('.elementor-loop-container, ul.products');
		if (!grid) return () => {};
		widget.querySelectorAll('.ch-catalog-skeleton').forEach(node => node.remove());
		const skeleton = document.createElement('div');
		skeleton.className = append ? 'ch-catalog-skeleton ch-catalog-skeleton--more' : 'elementor-loop-container ch-catalog-skeleton';
		skeleton.setAttribute('aria-hidden', 'true');
		const columns = getComputedStyle(grid).gridTemplateColumns.split(' ').length;
		const count = append ? columns : Math.max(columns, Math.min(grid.children.length || columns * 2, columns * 2));
		for (let i = 0; i < count; i++) {
			const card = document.createElement('div'); card.className = 'ch-skeleton-card';
			card.innerHTML = '<div class="ch-skeleton-photo"></div><div class="ch-skeleton-body"><div class="ch-skeleton-line"></div><div class="ch-skeleton-line ch-skeleton-line--short"></div><div class="ch-skeleton-price"></div><div class="ch-skeleton-action"></div></div>';
			skeleton.append(card);
		}
		if (append) grid.append(skeleton);
		else grid.after(skeleton);
		return () => skeleton.remove();
	}

	function enhancePriceSteps(form) {
		const unit = form.dataset.priceUnit || '';
		const min = form.querySelector('[name="ch_min_price"]');
		const max = form.querySelector('[name="ch_max_price"]');
		const format = value => Number(value).toLocaleString('fa-IR');
		const controls = [];
		[min, max].filter(Boolean).forEach(input => {
			if (input.closest('.ch-price-stepper')) return;
			input.step = 'any';
			input.id ||= `ch-price-${input.name}-${document.querySelectorAll('.ch-price-stepper').length}`;
			const label = input.closest('label');
			if (label) label.htmlFor = input.id;
			const wrapper = document.createElement('span'); wrapper.className = 'ch-price-stepper';
			const minus = document.createElement('button'); minus.type = 'button'; minus.textContent = 'âˆ’';
			const plus = document.createElement('button'); plus.type = 'button'; plus.textContent = '+';
			const hint = document.createElement('span'); hint.className = 'ch-price-hint';
			hint.setAttribute('aria-live', 'polite');
			input.before(wrapper); wrapper.append(minus, input, plus); wrapper.after(hint);
			if (label) {
				const heading = document.createElement('span'); heading.className = 'ch-price-label';
				const title = document.createElement('span');
				[...label.childNodes].filter(node => node.nodeType === Node.TEXT_NODE).forEach(node => title.append(node));
				heading.append(title, hint); label.prepend(heading);
			}
			const next = direction => {
				const value = Math.max(0, Number(input.value) || (input === max ? Number(min?.value) : 0) || 0);
				const basis = direction < 0 ? Math.max(0, value - 1) : value;
				const step = basis < 1000000 ? 100000 : basis < 10000000 ? 1000000 : 10000000;
				let result = direction > 0 ? (Math.floor(value / step) + 1) * step : (Math.ceil(value / step) - 1) * step;
				result = Math.max(0, result);
				if (input === min && max && max.value !== '') result = Math.min(result, Number(max.value));
				if (input === max && min && min.value !== '') result = Math.max(result, Number(min.value));
				return result;
			};
			const sync = () => {
				const value = Number(input.value) || 0;
				minus.disabled = next(-1) === value;
				plus.disabled = next(1) === value;
				minus.setAttribute('aria-label', `کاهش ${input === min ? 'حداقل' : 'حداکثر'} قیمت به ${format(next(-1))} ${unit}`);
				plus.setAttribute('aria-label', `افزایش ${input === min ? 'حداقل' : 'حداکثر'} قیمت به ${format(next(1))} ${unit}`);
				minus.title = minus.getAttribute('aria-label'); plus.title = plus.getAttribute('aria-label');
				hint.textContent = input.value ? `${format(value)} ${unit}` : '';
			};
			const change = direction => {
				input.value = String(next(direction));
				input.dispatchEvent(new Event('input', { bubbles: true }));
				input.dispatchEvent(new Event('change', { bubbles: true }));
			};
			minus.addEventListener('click', () => change(-1)); plus.addEventListener('click', () => change(1));
			input.addEventListener('keydown', event => {
				if (event.key === 'ArrowUp' || event.key === 'ArrowDown') { event.preventDefault(); change(event.key === 'ArrowUp' ? 1 : -1); }
			});
			controls.push(sync);
		});
		const syncAll = () => controls.forEach(sync => sync());
		form.addEventListener('input', syncAll); form.addEventListener('change', syncAll); syncAll();
	}

	function enhanceCatalogSorting() {
		document.querySelectorAll('.woocommerce-ordering select.orderby').forEach((select, index) => {
			if (select.dataset.chEnhanced) return;
			select.dataset.chEnhanced = 'true';
			const wrapper = document.createElement('div');
			wrapper.className = 'ch-sort-select';
			const trigger = document.createElement('button');
			trigger.type = 'button'; trigger.className = 'ch-sort-trigger';
			trigger.id = `ch-sort-trigger-${index}`;
			trigger.setAttribute('aria-haspopup', 'menu');
			trigger.setAttribute('aria-expanded', 'false');
			const menu = document.createElement('div');
			menu.className = 'ch-sort-menu'; menu.id = `ch-sort-menu-${index}`;
			menu.setAttribute('role', 'menu'); menu.setAttribute('aria-labelledby', trigger.id); menu.hidden = true;
			trigger.setAttribute('aria-controls', menu.id);
			const label = select.form.querySelector(`label[for="${select.id}"]`);
			if (label) label.htmlFor = trigger.id;
			const results = select.closest('.ch-catalog-results');
			let request, committedValue = select.value;
			const status = document.createElement('p');
			status.className = 'ch-sort-status'; status.setAttribute('role', 'status'); status.hidden = true;
			if (results) select.form.closest('.ch-catalog-tools').after(status);
			const updateResults = async (url, push = true) => {
				request?.abort();
				const controller = new AbortController(); request = controller;
				results.setAttribute('aria-busy', 'true');
				const clearSkeleton = showProductSkeleton(results.querySelector('.elementor-widget-loop-grid'));
				status.hidden = true; status.textContent = '';
				try {
					const response = await fetch(url, { signal: controller.signal, credentials: 'same-origin' });
					if (!response.ok) throw new Error('catalog');
					const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
					const remoteResults = doc.querySelector('.ch-catalog-results');
					const current = results.querySelector('.elementor-widget-loop-grid');
					const remote = remoteResults?.querySelector('.elementor-widget-loop-grid');
					if (!current || !remote) throw new Error('listing');
					if (controller.signal.aborted) return;
					const replacement = document.importNode(remote, true);
					current.replaceWith(replacement);
					select.value = remoteResults.querySelector('select.orderby')?.value || select.value;
					committedValue = select.value; sync();
					if (push) history.pushState(null, '', url);
					document.querySelectorAll('.ch-sidebar-filters input[name="orderby"], .ch-catalog-filters input[name="orderby"]').forEach(input => { input.value = select.value; });
					enhanceInfiniteListings(results);
					window.elementorFrontend?.elementsHandler?.runReadyTrigger?.(window.jQuery?.(replacement));
				} catch (error) {
					if (error.name === 'AbortError') return;
					select.value = committedValue; sync();
					status.hidden = false;
					status.textContent = 'بارگذاری انجام نشد؛ لطفاً دوباره گزینه مرتب‌سازی را انتخاب کنید.';
				} finally {
					clearSkeleton();
					if (request === controller) results.removeAttribute('aria-busy');
				}
			};
			const sortResults = () => {
				const url = new URL(location.href);
				url.pathname = url.pathname.replace(/\/page\/\d+\/?$/, '/');
				for (const key of [...url.searchParams.keys()]) {
					if (key === 'paged' || key === 'product-page' || key.startsWith('e-page-')) url.searchParams.delete(key);
				}
				url.searchParams.set('orderby', select.value);
				updateResults(url);
			};
			if (results) {
				select.form.addEventListener('submit', event => { event.preventDefault(); sortResults(); });
				select.addEventListener('change', event => { event.stopImmediatePropagation(); sortResults(); }, true);
				results.addEventListener('click', event => {
					const link = event.target.closest('.elementor-pagination a');
					if (!link || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
					event.preventDefault(); event.stopPropagation(); updateResults(new URL(link.href));
				}, true);
				window.addEventListener('popstate', () => updateResults(new URL(location.href), false));
			}
			const buttons = [...select.options].map(option => {
				const button = document.createElement('button');
				button.type = 'button'; button.className = 'ch-sort-option';
				button.textContent = option.textContent; button.disabled = option.disabled;
				button.setAttribute('role', 'menuitemradio'); button.tabIndex = -1;
				button.addEventListener('click', () => {
					select.value = option.value; sync(); close(true);
					if (results) sortResults();
					else if (window.jQuery) window.jQuery(select).trigger('change');
					else select.dispatchEvent(new Event('change', { bubbles: true }));
				});
				menu.append(button); return button;
			});
			const sync = () => {
				trigger.textContent = select.selectedOptions[0]?.textContent || '';
				trigger.disabled = select.disabled;
				buttons.forEach((button, i) => button.setAttribute('aria-checked', String(select.options[i].selected)));
			};
			const close = (restoreFocus = false) => {
				menu.hidden = true; trigger.setAttribute('aria-expanded', 'false');
				if (restoreFocus) trigger.focus();
			};
			const open = () => {
				menu.hidden = false; trigger.setAttribute('aria-expanded', 'true');
				(buttons[select.selectedIndex] || buttons[0])?.focus();
			};
			trigger.addEventListener('click', () => menu.hidden ? open() : close());
			wrapper.addEventListener('keydown', event => {
				if (event.key === 'Escape') { event.preventDefault(); close(true); }
				if (event.key === 'Tab') close();
				if (['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) {
					event.preventDefault();
					if (menu.hidden) { open(); return; }
					const available = buttons.filter(button => !button.disabled);
					const current = available.indexOf(document.activeElement);
					const next = event.key === 'Home' ? 0 : event.key === 'End' ? available.length - 1 : (current + (event.key === 'ArrowDown' ? 1 : -1) + available.length) % available.length;
					available[next]?.focus();
				}
			});
			document.addEventListener('pointerdown', event => { if (!wrapper.contains(event.target)) close(); });
			wrapper.addEventListener('focusout', event => { if (!wrapper.contains(event.relatedTarget)) close(); });
			select.addEventListener('change', sync);
			wrapper.append(trigger, menu); select.after(wrapper); select.hidden = true; sync();
		});
	}

	function enhanceGalleryCounter() {
		if (!document.body.classList.contains('single-product') && !document.querySelector('.ch-product-single')) return;
		const localize = (counter) => {
			const match = counter.textContent.trim().match(/^([0-9۰-۹٠-٩]+)\s*\/\s*([0-9۰-۹٠-٩]+)$/);
			if (!match) return;
			const persianDigits = (value) => value.replace(/[0-9٠-٩]/g, (digit) => {
				const code = digit.charCodeAt(0);
				return '۰۱۲۳۴۵۶۷۸۹'[code >= 1632 ? code - 1632 : code - 48];
			});
			counter.textContent = `تصویر ${persianDigits(match[1])} از ${persianDigits(match[2])}`;
		};
		const bind = (counter) => {
			counter.setAttribute('role', 'status');
			counter.setAttribute('aria-live', 'polite');
			counter.setAttribute('aria-atomic', 'true');
			new MutationObserver(() => localize(counter)).observe(counter, { childList: true, characterData: true, subtree: true });
			localize(counter);
		};
		const counter = document.querySelector('.pswp__counter');
		if (counter) {
			bind(counter);
			return;
		}
		const observer = new MutationObserver(() => {
			const addedCounter = document.querySelector('.pswp__counter');
			if (!addedCounter) return;
			observer.disconnect();
			bind(addedCounter);
		});
		observer.observe(document.body, { childList: true, subtree: true });
	}

	function syncHeaderNavigation(header) {
		// Elementor may cache a header rendered on another page, including e-current.
		const path = window.location.pathname.replace(/\/+$/, '') || '/';
		header.querySelectorAll('.ch-mega-nav .e-n-menu-title-container[href]').forEach((link) => {
			const url = new URL(link.href, window.location.href);
			const target = url.pathname.replace(/\/+$/, '') || '/';
			const exact = path === target;
			const productSection = target === '/shop' && (document.body.classList.contains('single-product') || document.body.classList.contains('tax-product_cat'));
			const active = url.origin === window.location.origin && (exact || (target !== '/' && path.startsWith(`${target}/`)) || productSection);
			link.closest('.e-n-menu-title')?.classList.toggle('e-current', active);
			if (active) link.setAttribute('aria-current', exact ? 'page' : 'location');
			else link.removeAttribute('aria-current');
		});
	}

	function enhanceHeader() {
		const header = document.querySelector('.ch-header');
		if (header) syncHeaderNavigation(header);
		if (!header || header.querySelector('.ch-header-search-shortcut')) return;
		const searchQuery = window.chidemoonPublicDesign?.searchQuery || '';
		if (searchQuery) {
			document.querySelectorAll('.ch-header-search .e-search-input, .ch-page-search .e-search-input').forEach((input) => {
				if (!input.value) {
					input.value = searchQuery;
					input.defaultValue = searchQuery;
				}
			});
		}
		const search = header.querySelector('.ch-header-search');
		const input = search?.querySelector('.e-search-input');
		const menuToggle = header.querySelector('.ch-nav .e-n-menu-toggle, .ch-nav .elementor-menu-toggle');
		const row = header.querySelector('.e-con-inner') || header;
		if (!search || !input) return;
		if (!input.getAttribute('aria-label')) input.setAttribute('aria-label', 'جست‌وجو در چیدمون');

		const shortcut = document.createElement('button');
		shortcut.type = 'button';
		shortcut.className = 'ch-header-search-shortcut';
		shortcut.setAttribute('aria-label', 'جستجو در چیدمون');
		shortcut.setAttribute('aria-expanded', 'false');
		shortcut.setAttribute('aria-controls', 'ch-header-search-panel');
		shortcut.title = 'جستجو';
		shortcut.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8"/><path d="m16 16 4.5 4.5"/></svg>';
		const searchShell = document.createElement('div');
		searchShell.className = 'ch-header-search-shell';
		searchShell.appendChild(shortcut); row.appendChild(searchShell);
		const panel = document.createElement('div');
		panel.id = 'ch-header-search-panel'; panel.className = 'ch-header-search-panel'; panel.inert = true; panel.setAttribute('aria-hidden','true');
		panel.append(search); searchShell.append(panel);
		input.placeholder = 'جستجو در چیدمون';
		input.setAttribute('enterkeyhint', 'search');
		input.addEventListener('keydown', event => {
			if (event.key === 'Enter' && !event.isComposing) {
				event.preventDefault();
				event.stopPropagation();
				input.form?.requestSubmit();
			}
		});
		header.classList.add('ch-header-enhanced');
		const menuPanel = header.querySelector('.e-n-menu-wrapper');
		const mobileMenu = window.matchMedia('(max-width: 1024px)');
		const menuHeading = menuPanel?.querySelector('.e-n-menu-heading');
		const originalItems = menuHeading ? [...menuHeading.children] : [];
		const homeItem = originalItems.find(item => {
			const link = item.querySelector('.e-n-menu-title-container[href]');
			return link && new URL(link.href).pathname === '/';
		});
		homeItem?.classList.add('ch-menu-home');
		// Elementor's hover setting also applies to mouse-driven narrow windows.
		['mouseover', 'mouseenter', 'mouseout', 'mouseleave', 'pointerover', 'pointerenter', 'pointerout', 'pointerleave'].forEach(type => {
			header.addEventListener(type, event => {
				if (mobileMenu.matches && event.target.closest('.e-n-menu-item')) event.stopImmediatePropagation();
			}, true);
		});

		let drawerHeading;
		let bottomDrawerOpen = false;
		if (menuPanel && menuToggle) {
			const bottomNav = document.createElement('nav');
			bottomNav.className = 'ch-mobile-bottom-nav';
			bottomNav.setAttribute('aria-label', 'منوی اصلی موبایل');
			const entries = [
				['خانه', '/', 'M3 10 12 3l9 7v9a2 2 0 0 1-2 2h-4v-8H9v8H5a2 2 0 0 1-2-2Z'],
				['ایده‌ها', '/shop-the-look/', 'M6 5h12a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2zM4 16l5-5 4 4 3-3 4 4M15 8h1'],
				['فروشگاه', '/shop/', 'M4 8h16l1 12H3L4 8zM8 9V7a4 4 0 0 1 8 0v2'],
				['دسته‌بندی', '/categories/', 'M5.5 4h3A1.5 1.5 0 0 1 10 5.5v3A1.5 1.5 0 0 1 8.5 10h-3A1.5 1.5 0 0 1 4 8.5v-3A1.5 1.5 0 0 1 5.5 4zM15.5 4h3A1.5 1.5 0 0 1 20 5.5v3a1.5 1.5 0 0 1-1.5 1.5h-3A1.5 1.5 0 0 1 14 8.5v-3A1.5 1.5 0 0 1 15.5 4zM5.5 14h3a1.5 1.5 0 0 1 1.5 1.5v3A1.5 1.5 0 0 1 8.5 20h-3A1.5 1.5 0 0 1 4 18.5v-3A1.5 1.5 0 0 1 5.5 14zM15.5 14h3a1.5 1.5 0 0 1 1.5 1.5v3a1.5 1.5 0 0 1-1.5 1.5h-3a1.5 1.5 0 0 1-1.5-1.5v-3a1.5 1.5 0 0 1 1.5-1.5z', '.ch-category-tree'],
				['راهنمای خرید', '/guides/', 'M12 6Q7 3 2 5v14q5-2 10 1 5-3 10-1V5q-5-2-10 1v14']
			];
			let drawerTrigger;
			for (const [label, path, icon, selector] of entries) {
				const item = selector && originalItems.find(entry => entry.querySelector(selector));
				const toggle = item && item.querySelector('.e-n-menu-dropdown-icon');
				const control = document.createElement(toggle ? 'button' : 'a');
				if (toggle) {
					control.type = 'button';
					control.setAttribute('aria-haspopup', 'true');
					control.addEventListener('click', () => {
						drawerTrigger = control;
						originalItems.forEach(entry => entry.classList.toggle('ch-bottom-menu-selected', entry === item));
						bottomDrawerOpen = true;
						item.dispatchEvent(new Event('ch-menu-open'));
						syncHeader();
					});
				} else control.href = path;
				if (location.pathname === path) control.setAttribute('aria-current', 'page');
				const symbol = document.createElement('span');
				symbol.setAttribute('aria-hidden', 'true');
				symbol.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path/></svg>';
				symbol.querySelector('path').setAttribute('d', icon);
				control.append(symbol, label);
				control.addEventListener('pointerdown', event => {
					if (event.pointerType === 'touch') control.classList.add('is-pressed');
				});
				for (const type of ['pointerup', 'pointercancel', 'pointerleave', 'lostpointercapture']) {
					control.addEventListener(type, () => control.classList.remove('is-pressed'));
				}
				if (path === '/categories/') control.dataset.categoryTrigger = 'true';
				bottomNav.append(control);
			}
			document.body.append(bottomNav);
			document.body.classList.add('ch-has-bottom-nav');
			const lookMenu = menuPanel.querySelector('.ch-look-menu--simple');
			const lookTools = document.querySelector('.ch-look-browse > .ch-look-tools');
			if (lookMenu && lookTools && location.pathname.replace(/\/$/, '') === '/shop-the-look') {
				const shortcuts = lookMenu.cloneNode(true);
				shortcuts.querySelector('.ch-look-menu-index')?.remove();
				shortcuts.className = 'ch-mobile-look-shortcuts';
				lookTools.prepend(shortcuts);
			}
			menuToggle.setAttribute('aria-label', 'باز کردن منو');
			drawerHeading = document.createElement('div');
			drawerHeading.className = 'ch-drawer-heading';
			drawerHeading.innerHTML = '<div><strong>چیدمون</strong><span>خانه، به سلیقه تو</span></div>';
			const brandImage = header.querySelector('.ch-brand-logo img');
			if (brandImage) {
				const drawerLogo = brandImage.cloneNode();
				drawerLogo.className = 'ch-drawer-brand-image';
				drawerLogo.removeAttribute('fetchpriority');
				drawerHeading.querySelector('strong').replaceChildren(drawerLogo);
			}
			drawerHeading.tabIndex = -1;
			menuPanel.prepend(drawerHeading);
			const backdrop = document.createElement('button');
			backdrop.className = 'ch-drawer-backdrop';
			backdrop.type = 'button';
			backdrop.tabIndex = -1;
			backdrop.setAttribute('aria-label', 'بستن منو');
			header.appendChild(backdrop);
			const closeMenu = () => {
				bottomDrawerOpen = false;
				menuPanel.querySelector('.ch-bottom-menu-selected')?.dispatchEvent(new Event('ch-menu-close'));
				if (menuToggle.getAttribute('aria-expanded') === 'true') menuToggle.click();
				syncHeader();
				(drawerTrigger || menuToggle).focus({ preventScroll: true });
			};
			const drawerClose = document.createElement('button');
			drawerClose.type = 'button'; drawerClose.textContent = '×'; drawerClose.setAttribute('aria-label', 'بستن منو');
			drawerClose.addEventListener('click', closeMenu); drawerHeading.append(drawerClose);
			backdrop.addEventListener('click', closeMenu);
			document.addEventListener('keydown', event => {
				if (!document.body.classList.contains('ch-mobile-menu-open')) return;
				if (event.key === 'Escape') { event.preventDefault(); closeMenu(); }
				if (event.key === 'Tab') {
					const targets = Array.from(menuPanel.querySelectorAll('a[href], button, input')).filter(el => el.getClientRects().length && !el.disabled && el.tabIndex >= 0);
					const first = targets[0], last = targets[targets.length - 1];
					if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last?.focus(); }
					else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first?.focus(); }
				}
			});
		}
		function closeSearch() {
			searchShell.classList.remove('is-expanded');
			shortcut.setAttribute('aria-label','باز کردن جستجو'); shortcut.title='جستجو';
			panel.inert = true; panel.setAttribute('aria-hidden','true'); shortcut.setAttribute('aria-expanded', 'false');
		}
		function fitSearch() {
			const trigger = searchShell.getBoundingClientRect();
			let right = Math.min(row.getBoundingClientRect().right, document.documentElement.clientWidth);
			if (mobileMenu.matches) {
				for (const image of header.querySelectorAll('.ch-brand-logo img')) {
					const logo = image.getBoundingClientRect();
					if (logo.width && logo.left > trigger.right && logo.top < trigger.bottom && logo.bottom > trigger.top) {
						right = Math.min(right, logo.left - 16);
					}
				}
			}
			const available = right - trigger.left;
			searchShell.style.setProperty('--ch-search-width', `${Math.max(trigger.width, Math.min(320, available))}px`);
			input.placeholder = mobileMenu.matches ? 'جستجو…' : 'جستجو در چیدمون';
		}
		document.addEventListener('click', event => {
			if (!searchShell.contains(event.target)) closeSearch();
		});
		panel.addEventListener('keydown', event => {
			if(event.key === 'Escape') { event.preventDefault(); closeSearch(); shortcut.focus({preventScroll:true}); }
		});
		shortcut.addEventListener('click', () => {
			if(menuToggle?.getAttribute('aria-expanded') === 'true')menuToggle.click();
			if(searchShell.classList.contains('is-expanded')){
				if (input.value.trim()) input.form?.requestSubmit();
				else closeSearch();
				return;
			}
			fitSearch(); searchShell.classList.add('is-expanded');
			shortcut.setAttribute('aria-label',input.value.trim() ? 'جستجو در چیدمون' : 'بستن جستجو'); shortcut.title=input.value.trim() ? 'جستجو' : 'بستن جستجو';
			panel.inert = false; panel.setAttribute('aria-hidden','false'); shortcut.setAttribute('aria-expanded','true');
			input.focus({preventScroll:true});
		});
		input.addEventListener('input', () => {
			if (!searchShell.classList.contains('is-expanded')) return;
			shortcut.setAttribute('aria-label', input.value.trim() ? 'جستجو در چیدمون' : 'بستن جستجو');
			shortcut.title = input.value.trim() ? 'جستجو' : 'بستن جستجو';
		});
		// Use a real document navigation, retaining the page before search in browser history.
		search.querySelector('form')?.addEventListener('submit', event => {
			event.preventDefault(); event.stopImmediatePropagation();
			if(!input.value.trim()){input.focus();return;}
			const form=event.currentTarget; const url=new URL(form.action || '/', location.href);
			url.search=''; new FormData(form).forEach((value,key)=>{if(typeof value==='string'&&value)url.searchParams.append(key,value);});
			closeSearch(); location.assign(url.href);
		},true);
		window.addEventListener('pageshow', closeSearch);
		window.addEventListener('pagehide', closeSearch);

		function syncHeader() {
			const mobile = window.matchMedia('(max-width: 1024px)').matches;
			if (menuHeading && homeItem) {
				if (mobile && menuHeading.firstElementChild !== homeItem) menuHeading.prepend(homeItem);
				else if (!mobile && menuHeading.firstElementChild !== originalItems[0]) originalItems.forEach(item => menuHeading.append(item));
			}
			const collapsedMenu = !!menuToggle && (mobile || getComputedStyle(menuToggle).display !== 'none');
			if (!mobile) bottomDrawerOpen = false;
			const menuOpen = bottomDrawerOpen || (collapsedMenu && (menuToggle.classList.contains('elementor-active') || menuToggle.getAttribute('aria-expanded') === 'true'));
			const wasOpen = document.body.classList.contains('ch-mobile-menu-open');
			document.body.classList.toggle('ch-mobile-menu-open', mobile && menuOpen);
			if (mobile && menuOpen && !wasOpen) drawerHeading?.focus({ preventScroll: true });
			if (menuOpen) closeSearch();
		}
		window.addEventListener('resize', syncHeader, { passive: true });
		window.addEventListener('resize', () => { if(searchShell.classList.contains('is-expanded'))fitSearch(); }, {passive:true});
		if (menuToggle) {
			new MutationObserver(syncHeader).observe(menuToggle, { attributes: true, attributeFilter: ['class', 'aria-expanded'] });
		}
		syncHeader();
	}

	function enhanceHomeMosaic() {
		const mosaic = document.querySelector('body.home .ch-home-look-mosaic');
		if (!mosaic) return;
		const cards = [...mosaic.querySelectorAll('.ch-home-look-card')];
		if (!cards.length) return;
		const tools = document.createElement('div');
		tools.className = 'ch-scene-tools';
		tools.innerHTML = '<label><input type="checkbox" checked>محصولات روی عکس</label>';
		tools.querySelector('input').addEventListener('change', event => {
			mosaic.classList.toggle('ch-hide-points', !event.target.checked);
		});
		if (cards.length > 1) {
			const nav = document.createElement('div');
			nav.className = 'ch-scene-pages';
			nav.innerHTML = '<button type="button" aria-label="عکس قبلی">قبلی</button><span aria-live="polite"></span><button type="button" aria-label="عکس بعدی">بعدی</button>';
			const [prev, count, next] = nav.children;
			const number = new Intl.NumberFormat('fa-IR');
			let index = 0;
			const sync = () => {
				const viewport = mosaic.getBoundingClientRect();
				const visible = cards.findIndex(card => {
					const rect = card.getBoundingClientRect();
					return rect.left <= viewport.x + viewport.width / 2 && rect.right >= viewport.x + viewport.width / 2;
				});
				if (visible < 0) return;
				index = visible;
				const label = number.format(index + 1) + ' از ' + number.format(cards.length);
				if (count.textContent !== label) count.textContent = label;
				prev.setAttribute('aria-disabled', String(index === 0));
				next.setAttribute('aria-disabled', String(index === cards.length - 1));
			};
			const move = offset => cards[index + offset]?.scrollIntoView({
				block: 'nearest', inline: 'start',
				behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth'
			});
			prev.addEventListener('click', () => move(-1));
			next.addEventListener('click', () => move(1));
			mosaic.addEventListener('scroll', sync, { passive: true });
			new ResizeObserver(sync).observe(mosaic);
			tools.append(nav);
			sync();
		}
		mosaic.before(tools);
	}

	function enhanceSceneHotspots() {
		document.querySelectorAll('.ch-scene-canvas:not([data-ready])').forEach((canvas) => {
			canvas.dataset.ready = 'true';
			const home = canvas.closest('body.home .ch-home-look-card');
			let active, closeTimer, listeners;
			const panelFor = button => canvas.querySelector('#' + CSS.escape(button.getAttribute('aria-controls')));
			// Source percentages refer to the full image, not the cropped frame.
			if (canvas.closest('.ch-home-look-card')) {
				const image = canvas.querySelector('img.ch-scene-image');
				const points = [...canvas.querySelectorAll('.ch-scene-point')].map(button => ({ button, x: parseFloat(button.style.left) / 100, y: parseFloat(button.style.top) / 100 }));
				const mapPoints = () => {
					// Use the original aspect ratio before decode and across rounded srcset variants.
					const sourceWidth = Number(image?.getAttribute('width')) || image?.naturalWidth;
					const sourceHeight = Number(image?.getAttribute('height')) || image?.naturalHeight;
					if (!sourceWidth || !sourceHeight) return;
					const w = canvas.clientWidth, h = canvas.clientHeight;
					const scale = Math.max(w / sourceWidth, h / sourceHeight);
					const iw = sourceWidth * scale, ih = sourceHeight * scale;
					const position = getComputedStyle(image).objectPosition.split(' ').map(parseFloat);
					const offsetX = (w - iw) * (Number.isFinite(position[0]) ? position[0] / 100 : .5);
					const offsetY = (h - ih) * (Number.isFinite(position[1]) ? position[1] / 100 : .5);
					points.forEach(({ button, x, y }) => {
						const px = x * iw + offsetX, py = y * ih + offsetY;
						// Keep the marker inside the photo when a product is right at the crop edge.
						const inset = home ? 14 : 0;
						button.style.left = Math.max(inset, Math.min(w - inset, px)) + 'px';
						button.style.top = Math.max(inset, Math.min(h - inset, py)) + 'px';
						button.hidden = px < 0 || px > w || py < 0 || py > h;
					});
				};
				image?.addEventListener('load', mapPoints);
				new ResizeObserver(mapPoints).observe(canvas);
				mapPoints();
			}
			const close = () => {
				clearTimeout(closeTimer);
				listeners?.abort();
				canvas.querySelectorAll('.ch-scene-popover').forEach(p => { if (p.hidePopover && p.matches(':popover-open')) p.hidePopover(); p.hidden = true; });
				canvas.querySelectorAll('.ch-scene-point').forEach(b => b.setAttribute('aria-expanded', 'false'));
				active = null;
			};
			const position = () => {
				if (!active) return;
				const panel = panelFor(active);
				if (!panel) return;
				const c = canvas.getBoundingClientRect(), b = active.getBoundingClientRect();
				if (home && (active.hidden || !b.width || b.bottom <= 0 || b.top >= innerHeight ||
					b.right <= 0 || b.left >= innerWidth)) {
					close();
					return;
				}
				if (matchMedia('(max-width: 640px)').matches && panel.showPopover) {
					panel.setAttribute('popover', 'manual');
					if (!panel.matches(':popover-open')) panel.showPopover();
					const width = document.documentElement.clientWidth;
					const height = document.documentElement.clientHeight;
					const left = (b.left + b.right - panel.offsetWidth) / 2;
					const cardLeft = Math.max(12, Math.min(left, width - panel.offsetWidth - 12));
					const cardHeight = panel.offsetHeight;
					const clampTop = top => Math.max(12, Math.min(top, height - cardHeight - 12));
					const below = clampTop(b.bottom + 8);
					const above = clampTop(b.top - cardHeight - 8);
					const points = [...canvas.querySelectorAll('.ch-scene-point:not([hidden])')].map(point => point.getBoundingClientRect());
					const covered = top => points.filter(point => point.right > cardLeft &&
						point.left < cardLeft + panel.offsetWidth && point.bottom > top && point.top < top + cardHeight).length;
					panel.style.setProperty('--ch-mobile-card-x', cardLeft + 'px');
					panel.style.setProperty('--ch-mobile-card-y', (covered(above) < covered(below) ? above : below) + 'px');
					return;
				}
				if (panel.hidePopover && panel.matches(':popover-open')) panel.hidePopover();
				panel.removeAttribute('popover');
				const x = b.left - c.left + b.width / 2;
				let y = b.bottom - c.top + 10;
				const above = b.top - c.top - panel.offsetHeight - 10;
				if (y + panel.offsetHeight > c.height && above >= 8) y = above;
				if (canvas.closest('.ch-home-look-strip')) {
					y = Math.max(8, Math.min(y, c.height - panel.offsetHeight - 8));
				}
				const mobile = matchMedia('(max-width: 640px)').matches;
				const homeStrip = mobile && canvas.closest('body.home .ch-home-look-strip');
				const mobileHero = mobile && canvas.closest('.ch-home-look-mosaic');
				const stripBounds = homeStrip && homeStrip.getBoundingClientRect();
				const leftEdge = stripBounds ? Math.max(0, stripBounds.left) - c.left : mobileHero ? -c.left : 0;
				const rightEdge = stripBounds ? Math.min(document.documentElement.clientWidth, stripBounds.right) - c.left :
					mobileHero ? document.documentElement.clientWidth - c.left : c.width;
				const gutter = homeStrip ? 6 : 12;
				panel.style.left = `${Math.max(leftEdge + gutter, Math.min(x - panel.offsetWidth / 2, rightEdge - panel.offsetWidth - gutter))}px`;
				panel.style.top = `${Math.max(8, y)}px`;
				panel.style.setProperty('--ch-hotspot-left', panel.style.left);
				panel.style.setProperty('--ch-hotspot-top', panel.style.top);
			};
			const open = (button) => {
				const panel = panelFor(button);
				if (!panel) return;
				close(); active = button;
				// Only the open card needs viewport listeners. Room changes discard entire canvases.
				listeners = new AbortController();
				const signal = listeners.signal;
				document.addEventListener('click', e => { if (!canvas.contains(e.target)) close(); }, { signal });
				window.addEventListener('resize', position, { passive: true, signal });
				window.addEventListener('scroll', position, { passive: true, capture: true, signal });
				window.addEventListener('pagehide', close, { signal });
				{
					const image = panel.querySelector('img');
					if (image && !image.dataset.hotspotImageReady) {
						image.dataset.hotspotImageReady = 'true';
						const hideBrokenImage = () => {
							panel.classList.add('ch-hotspot-image-unavailable');
							position();
						};
						image.addEventListener('error', hideBrokenImage, { once: true });
						image.addEventListener('load', position);
						image.loading = 'eager';
						if (image.complete && image.currentSrc && !image.naturalWidth) hideBrokenImage();
					}
				}
				// Opening a product must not scroll the image strip.
				panel.hidden = false;
				button.setAttribute('aria-expanded', 'true'); position();
			};
			canvas.querySelectorAll('.ch-scene-point').forEach(button => {
				let touchWasOpen = false;
				let touchActivation = false;
				button.addEventListener('pointerdown', event => {
					touchActivation = event.pointerType === 'touch' || event.pointerType === 'pen';
					touchWasOpen = touchActivation && active === button;
				});
				button.addEventListener('pointerenter', event => { if (event.pointerType === 'mouse') open(button); });
				button.addEventListener('pointerleave', event => {
					if (event.pointerType === 'mouse' && active === button) closeTimer = setTimeout(close, 240);
				});
				const panel = panelFor(button);
				panel?.addEventListener('pointerenter', event => {
					if (event.pointerType === 'mouse' && active === button) clearTimeout(closeTimer);
				});
				panel?.addEventListener('pointerleave', event => {
					if (event.pointerType === 'mouse' && active === button) close();
				});
				button.addEventListener('focus', () => { if (!home) open(button); });
				button.addEventListener('click', event => {
					if ((event.detail && touchWasOpen) || (home && !event.detail && active === button)) close();
					else {
						open(button);
						if (!home && event.detail && touchActivation) closeTimer = setTimeout(close, 2000);
					}
					touchWasOpen = false;
					touchActivation = false;
				});
			});
			canvas.addEventListener('focusout', e => { if (!canvas.contains(e.relatedTarget)) close(); });
			canvas.addEventListener('keydown', e => {
				if (e.key === 'Escape') { const button = active; close(); if (button) { button.focus(); close(); } }
			});
		});
	}

	// Keep browsing context on this history entry, including when Back rebuilds the page.
	function rememberHomeRows(root, currentRoom, select) {
		const main = root.closest('body.home .ch-main');
		if (!main) return;
		const rows = main.querySelectorAll('.ch-home-look-mosaic, .ch-home-room-tabs, .ch-home-look-strip, .ch-home-products-row .elementor-loop-container');
		const toggle = main.querySelector('.ch-scene-tools input');
		document.addEventListener('click', event => {
			if (event.defaultPrevented || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
			if (!event.target.closest('a[href]:not([target="_blank"], [role="tab"]), .chidemoon-compare-bar__go')) return;
			const chHome = {
				room: currentRoom(),
				offsets: Array.from(rows, row => row.scrollLeft),
				points: toggle?.checked
			};
			history.replaceState({ ...history.state, chHome }, '');
		});

		const saved = history.state?.chHome;
		if (!saved || !Array.isArray(saved.offsets) || performance.getEntriesByType('navigation')[0]?.type !== 'back_forward') return;
		if (toggle && saved.points === false) {
			toggle.checked = false;
			toggle.dispatchEvent(new Event('change'));
		}
		const tab = [...root.querySelectorAll('a[data-room]')].find(item => item.dataset.room === saved.room);
		const restore = (row, index) => {
			if (Number.isFinite(saved.offsets[index])) row.scrollLeft = saved.offsets[index];
		};
		rows.forEach((row, index) => {
			if (row.matches('.ch-home-look-strip') && saved.room) {
				if (tab) select(tab).then(() => {
					if (currentRoom() === saved.room) restore(row, index);
				});
			} else restore(row, index);
		});
	}

	function enhanceHomeLookTabs() {
		document.querySelectorAll('.ch-home-looks-tabs:not([data-tabs-ready])').forEach(root => {
			root.dataset.tabsReady = 'true';
			const nav = root.querySelector('.ch-home-room-tabs');
			const tabs = [...nav.querySelectorAll('a[data-room], a[data-style]')];
			const panel = root.querySelector('.ch-home-look-strip');
			const status = root.querySelector('.ch-home-looks-status');
			const cache = new Map([['', panel.innerHTML]]);
			let controller, request = 0, active = tabs[0];
			nav.setAttribute('role', 'tablist');
			panel.setAttribute('role', 'tabpanel'); panel.tabIndex = 0;
			const mark = tab => {
				tabs.forEach(item => { const selected = item === tab; item.classList.toggle('is-active', selected); item.setAttribute('aria-selected', String(selected)); item.tabIndex = selected ? 0 : -1; });
				panel.setAttribute('aria-labelledby', tab.id);
			};
			tabs.forEach(tab => { tab.setAttribute('role', 'tab'); tab.setAttribute('aria-controls', panel.id); });
			mark(active);
			const select = async tab => {
				controller?.abort(); const serial = ++request;
				status.classList.add('screen-reader-text');
				mark(tab); panel.setAttribute('aria-busy', 'true'); status.textContent = 'در حال دریافت جدیدترین چیدمان‌ها…';
				try {
					const room = tab.dataset.room;
					if (!cache.has(room)) {
						controller = new AbortController();
						const url = new URL(root.dataset.endpoint); url.searchParams.set('room', room);
						const response = await fetch(url, { signal: controller.signal });
						if (!response.ok) throw new Error('Could not load looks');
						const result = await response.json();
						if (typeof result.html !== 'string') throw new Error('Invalid looks response');
						cache.set(room, result.html);
					}
					if (serial !== request) return;
					panel.innerHTML = cache.get(room); panel.scrollLeft = 0; active = tab;
					enhanceSceneHotspots();
					status.textContent = `جدیدترین چیدمان‌ها برای ${tab.textContent.trim()} نمایش داده شد.`;
				} catch (error) {
					if (error.name === 'AbortError' || serial !== request) return;
					mark(active);
					status.classList.remove('screen-reader-text');
					status.textContent = `چیدمان‌های «${tab.textContent.trim()}» بارگذاری نشد. برای تلاش دوباره، همین گزینه را انتخاب کن.`;
				} finally { if (serial === request) panel.removeAttribute('aria-busy'); }
			};
			rememberHomeRows(root, () => active.dataset.room, select);
			tabs.forEach((tab, index) => {
				tab.addEventListener('click', event => { if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return; event.preventDefault(); select(tab); });
				tab.addEventListener('keydown', event => {
					let next;
					if (event.key === 'ArrowLeft') next = (index + 1) % tabs.length;
					if (event.key === 'ArrowRight') next = (index - 1 + tabs.length) % tabs.length;
					if (event.key === 'Home') next = 0;
					if (event.key === 'End') next = tabs.length - 1;
					if (next === undefined) return;
					event.preventDefault(); tabs[next].focus(); select(tabs[next]);
				});
			});
		});
	}

	function enhanceLookDescriptions() {
		document.querySelectorAll('.single-product .elementor-widget-theme-post-content, .single-product #tab-description').forEach((container, index) => {
			if (container.querySelector('.elementor-widget-theme-post-content, .ch-product-intro') || !container.textContent.trim()) return;
			const intro = document.createElement('div');
			intro.className = 'ch-product-intro';
			const copy = document.createElement('div');
			copy.className = 'ch-look-description-copy';
			copy.id = 'ch-product-intro-' + index;
			const button = document.createElement('button');
			button.type = 'button';
			button.hidden = true;
			button.className = 'ch-look-description-toggle';
			button.setAttribute('aria-controls', copy.id);
			const content = container.querySelector(':scope > .elementor-widget-container') || container;
			const heading = content.querySelector(':scope > h2:first-child');
			copy.append(...Array.from(content.childNodes).filter(node => node !== heading));
			intro.append(copy, button);
			content.append(intro);
		});
		document.querySelectorAll('.ch-look-description, .ch-product-intro').forEach(description => {
			const copy = description.querySelector('.ch-look-description-copy');
			const button = description.querySelector('.ch-look-description-toggle');
			if (!copy || !button) return;
			const text = copy.innerText.trim().replace(/\n(?:[ \t]*\n)+/g, '\n');
			if (!text) return;

			const characters = Array.from(text);
			const preview = document.createElement('p');
			preview.className = 'ch-look-description-preview';
			copy.before(preview);
			let expanded = false;
			const fits = () => preview.scrollHeight <= preview.clientHeight + 1;
			const update = () => {
				preview.hidden = false;
				preview.textContent = text;
				const hasMore = !fits();
				if (hasMore && !expanded) {
					let min = 0;
					let max = characters.length;
					const excerpt = length => characters.slice(0, length).join('').trimEnd().replace(/[.،؛…]+$/u, '') + '…';
					while (min < max) {
						const middle = Math.ceil((min + max) / 2);
						preview.textContent = excerpt(middle);
						if (fits()) min = middle;
						else max = middle - 1;
					}
					preview.textContent = excerpt(min);
				}
				preview.hidden = expanded || !hasMore;
				if (preview.hidden) preview.textContent = '';
				copy.hidden = !preview.hidden;
				button.hidden = !hasMore;
				button.setAttribute('aria-expanded', String(expanded));
				button.textContent = expanded ? 'نمایش کمتر' : 'نمایش بیشتر';
			};
			button.addEventListener('click', () => {
				expanded = !expanded;
				update();
			});
			update();
			let width = description.clientWidth;
			new ResizeObserver(() => {
				if (description.clientWidth === width) return;
				width = description.clientWidth;
				update();
			}).observe(description);
			document.fonts.ready.then(update);
		});
	}

	function onReady() {
		enhanceHorizontalRows();
		document.querySelectorAll('.ch-idea-group-tabs').forEach(root => {
			const tabs = [...root.querySelectorAll('[data-panel]')];
			const loadPreview = async panel => {
				const status = panel.querySelector('[data-preview-url]');
				if (!status || status.hasAttribute('aria-busy')) return;
				status.setAttribute('aria-busy', 'true');
				const controller = new AbortController();
				const timer = setTimeout(() => controller.abort(), 15000);
				try {
					const response = await fetch(status.dataset.previewUrl, {signal: controller.signal});
					if (!response.ok) throw Error();
					const data = await response.json();
					if (typeof data.html !== 'string' || !data.html.includes('ch-look-gallery')) throw Error();
					status.insertAdjacentHTML('beforebegin', data.html);
					status.remove();
					enhanceSceneHotspots();
					if (!panel.hidden) window.dispatchEvent(new Event('resize'));
				} catch {
					status.textContent = 'دریافت چیدمان‌ها انجام نشد. دوباره تب را انتخاب کنید یا وارد صفحه دسته شوید.';
					status.removeAttribute('aria-busy');
				} finally { clearTimeout(timer); }
			};
			root.querySelector('nav').setAttribute('role', 'tablist');
			const select = tab => {
				tabs.forEach(item => { const active = item === tab; item.classList.toggle('is-active', active); item.setAttribute('aria-selected', String(active)); item.tabIndex = active ? 0 : -1; document.getElementById(item.dataset.panel).hidden = !active; });
				loadPreview(document.getElementById(tab.dataset.panel));
				window.dispatchEvent(new Event('resize'));
			};
			tabs.forEach((tab, index) => {
				tab.setAttribute('role', 'tab'); tab.setAttribute('aria-controls', tab.dataset.panel);
				document.getElementById(tab.dataset.panel).setAttribute('role', 'tabpanel');
				tab.addEventListener('click', event => { if(event.ctrlKey || event.metaKey || event.shiftKey) return; event.preventDefault(); select(tab); });
				tab.addEventListener('keydown', event => { let next; if(event.key === 'ArrowLeft') next = (index+1)%tabs.length; if(event.key === 'ArrowRight') next = (index+tabs.length-1)%tabs.length; if(event.key === 'Home') next=0; if(event.key === 'End') next=tabs.length-1; if(next!==undefined){event.preventDefault();tabs[next].focus();select(tabs[next]);} });
			});
			if(tabs.length) select(tabs[0]);
		});
		enhanceHomeMosaic();
		enhanceHomeLookTabs();
		enhanceStorefront();
		enhanceLookDescriptions();
		document.querySelectorAll('button.ch-home-about-more').forEach(button => {
			const text = document.getElementById(button.getAttribute('aria-controls'));
			if (!text) return;
			const setExpanded = expanded => {
				text.hidden = !expanded;
				button.setAttribute('aria-expanded', String(expanded));
				button.textContent = expanded ? 'نمایش کمتر' : 'نمایش بیشتر';
			};
			button.addEventListener('click', () => setExpanded(text.hidden));
			setExpanded(false);
			button.hidden = false;
		});
		enhanceSceneHotspots();
		document.querySelectorAll('body.single-product .woocommerce-breadcrumb').forEach(trail => {
			const title = trail.lastChild;
			if (title?.nodeType !== Node.TEXT_NODE) return;
			const words = title.data.trim().split(/\s+/u);
			if (words.length > 6) title.data = words.slice(0, 6).join(' ').replace(/[،,؛]+$/u, '') + '…';
		});
		enhanceGalleryCounter();
		if (!document.body.classList.contains('home')) {
			document.querySelectorAll('.ch-breadcrumb, .woocommerce-breadcrumb').forEach(trail => {
				const links = [...trail.querySelectorAll('a[href]')];
				const parent = links.reverse().find(link => link.pathname !== location.pathname);
				const back = document.createElement('a');
				back.className = 'ch-trail-back';
				back.href = parent?.href || '/';
				back.setAttribute('aria-label', 'بازگشت');
				back.innerHTML = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12h18m-7-7 7 7-7 7"/></svg>';
				back.addEventListener('click', event => {
					if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
					if (history.length > 1 && document.referrer.startsWith(location.origin + '/')) {
						event.preventDefault();
						history.back();
					}
				});
				trail.prepend(back);
			});
		}
		document.querySelectorAll('body.single-product .woocommerce-product-gallery').forEach(gallery => {
			const positionExpand = () => {
				const slide = gallery.querySelector('.woocommerce-product-gallery__image.flex-active-slide') || gallery.querySelector('.woocommerce-product-gallery__image');
				const img = slide?.querySelector('img:not(.zoomImg)');
				if (!img?.naturalWidth) return;
				const scale = Math.min(img.clientWidth / img.naturalWidth, img.clientHeight / img.naturalHeight);
				const top = img.getBoundingClientRect().top - gallery.getBoundingClientRect().top;
				gallery.style.setProperty('--photo-x', (gallery.clientWidth - scale * img.naturalWidth) / 2 + 'px');
				gallery.style.setProperty('--photo-y', top + (img.clientHeight - scale * img.naturalHeight) / 2 + 'px');
			};
			new ResizeObserver(positionExpand).observe(gallery);
			new MutationObserver(positionExpand).observe(gallery, {subtree:true, attributes:true, attributeFilter:['class']});
			gallery.addEventListener('load', positionExpand, true);
		});
		const adminBar = document.getElementById('wpadminbar');
		if (adminBar) {
			const syncAdminOffset = () => document.documentElement.style.setProperty('--ch-admin-bar-offset', `${Math.max(0, adminBar.getBoundingClientRect().bottom)}px`);
			window.addEventListener('scroll', syncAdminOffset, { passive: true });
			window.addEventListener('resize', syncAdminOffset, { passive: true });
			syncAdminOffset();
		}

		enhanceHeader();
		// Elementor replaces widget markup while editing; enhance each new header once.
		new MutationObserver(() => { enhanceHeader(); enhanceSceneHotspots(); enhanceHomeLookTabs(); }).observe(document.body, { childList: true, subtree: true });
	}

	function enhanceInfiniteListings(root = document) {
		// Keep normal pagination as a no-JS/error fallback. Each listing owns its next URL.
		if ('IntersectionObserver' in window) root.querySelectorAll('.elementor-widget-loop-grid, .elementor-widget-woocommerce-products, .elementor-widget-woocommerce-archive-products, .ch-editorial-feed, .ch-chooser-results').forEach(widget => {
			const grid = widget.querySelector('.elementor-loop-container, ul.products, .elementor-posts-container, .ch-chooser-list');
			const pagination = widget.querySelector('.elementor-pagination, .woocommerce-pagination, .ch-chooser-pagination');
			if (!grid || !pagination || widget.dataset.chInfinite) return;
			widget.dataset.chInfinite = 'true';
			const nextPage = nav => nav?.querySelector('a.next')?.href || nav?.querySelector('[aria-current="page"]')?.nextElementSibling?.closest('a')?.href;
			let next = nextPage(pagination), busy = false;
			if (!next) return;
			const catalog = Boolean(widget.closest('.ch-catalog-results'));
			pagination.classList.add('ch-listing-pagination');
			const products = !catalog && (grid.matches('ul.products') || Boolean(grid.querySelector('.ch-native-card--product')));
			const completeRows = () => {
				if (!products) return;
				const cards = [...grid.children].filter(card => card.matches('.e-loop-item, li.product'));
				const layout = getComputedStyle(grid);
				const columns = layout.display === 'grid' ? layout.gridTemplateColumns.split(' ').length : 1;
				const remainder = next ? cards.length % columns : 0;
				cards.forEach((card, index) => card.classList.toggle('ch-pending-product-row', index >= cards.length - remainder));
			};
			const resize = new ResizeObserver(() => {
				if (!grid.isConnected || !next) resize.disconnect();
				else if (pagination.hidden) completeRows();
			});
			if (products) resize.observe(grid);
			const label = 'نمایش موارد بیشتر';
			const fetchPage = async url => {
				const response = await fetch(url, { signal: AbortSignal.timeout(12000), credentials: 'same-origin' });
				if (!response.ok) throw new Error('pagination');
				return new DOMParser().parseFromString(await response.text(), 'text/html');
			};
			const seen = new Set();
			const status = document.createElement(catalog ? 'p' : 'button');
			status.className = catalog ? 'ch-catalog-load-status' : 'ch-scroll-status';
			status.setAttribute('aria-live', 'polite');
			if (catalog) {
				status.setAttribute('role', 'status');
				pagination.hidden = true;
			} else {
				status.type = 'button';
				status.textContent = label;
			}
			pagination.after(status);
			const retry = document.createElement('button');
			retry.type = 'button';
			retry.className = 'ch-scroll-status';
			retry.textContent = 'بارگذاری بیشتر';
			retry.hidden = true;
			if (catalog) status.after(retry);
			const load = async () => {
				if (!widget.isConnected) { observer.disconnect(); return; }
				if (busy || !next || seen.has(next)) return;
				if (catalog) observer.unobserve(status);
				busy = true;
				retry.hidden = true;
				if (!catalog) status.disabled = true;
				status.textContent = 'در حال بارگذاری…';
				grid.setAttribute('aria-busy', 'true');
				const clearSkeleton = catalog ? showProductSkeleton(widget, true) : () => {};
				try {
					const url = next;
					const id = widget.dataset.id;
					let remote, source;
					for (let attempt = 0; ; attempt++) {
						try {
							const doc = await fetchPage(url);
							remote = id ? doc.querySelector(`[data-id="${id}"]`) :
								doc.querySelector(widget.matches('.ch-chooser-results') ? '.ch-chooser-results' : '.ch-editorial-feed');
							source = remote?.querySelector('.elementor-loop-container, ul.products, .elementor-posts-container, .ch-chooser-list');
							if (!source?.children.length) throw new Error('listing');
							break;
						} catch (error) {
							if (!catalog || attempt >= 2 || !widget.isConnected) throw error;
							await new Promise(resolve => setTimeout(resolve, 400 * (attempt + 1)));
						}
					}
					if (catalog) pagination.hidden = true;
					[...source.children].forEach(child => grid.append(document.importNode(child, true)));
					const remotePagination = remote.querySelector('.elementor-pagination, .woocommerce-pagination, .ch-chooser-pagination');
					seen.add(url); next = nextPage(remotePagination);
					if (seen.has(next)) next = undefined;
					if (remotePagination) pagination.replaceChildren(...remotePagination.children);
					completeRows();
					if (next) {
						status.textContent = catalog ? '' : label;
						if (catalog) observer.observe(status);
					} else {
						observer.disconnect(); status.remove(); retry.remove();
					}
					window.elementorFrontend?.elementsHandler?.runReadyTrigger?.(window.jQuery?.(grid));
				} catch {
					observer.disconnect();
					pagination.hidden = false;
					grid.querySelectorAll('.ch-pending-product-row').forEach(card => card.classList.remove('ch-pending-product-row'));
					status.textContent = catalog ? 'بارگذاری خودکار انجام نشد.' : 'بارگذاری انجام نشد؛ تلاش دوباره';
					if (catalog) retry.hidden = false;
				} finally {
					clearSkeleton(); busy = false;
					if (!catalog) status.disabled = false;
					grid.removeAttribute('aria-busy');
				}
			};
			if (!catalog) status.addEventListener('click', load);
			else retry.addEventListener('click', load);
			const observer = new IntersectionObserver(entries => {
				if (!entries.some(entry => entry.isIntersecting)) return;
				load();
			}, { rootMargin: '350px' });
			observer.observe(status);
		});
	}

	function enhanceStorefront() {
		document.querySelectorAll('.ch-sidebar-filters, .ch-catalog-filters').forEach((form, index) => {
			const isLook = form.classList.contains('ch-look-filters');
			const filterTitle = isLook ? 'فیلترها' : 'فیلتر محصولات';
			enhancePriceSteps(form);
			form.querySelectorAll('.ch-facet-all').forEach(all => {
				const choices = [...all.closest('fieldset').querySelectorAll('input[name]')];
				all.addEventListener('change', () => {
					choices.forEach(input => { input.checked = false; });
					all.checked = true;
				});
				choices.forEach(input => input.addEventListener('change', () => { all.checked = !choices.some(choice => choice.checked); }));
			});
			const submit = form.querySelector('button[type="submit"]');
			const min = form.querySelector('[name="ch_min_price"]');
			const max = form.querySelector('[name="ch_max_price"]');
			const error = document.createElement('p'); error.className = 'ch-filter-error'; error.hidden = true; error.id = `ch-filter-error-${index}`; error.setAttribute('role', 'alert');
			if (max) { max.closest('fieldset')?.append(error); max.setAttribute('aria-describedby', [max.getAttribute('aria-describedby'), error.id].filter(Boolean).join(' ')); }
			const sync = () => {
				const reversed = !!(min?.value && max?.value && Number(min.value) > Number(max.value));
				error.hidden = !reversed; error.textContent = reversed ? 'حداکثر قیمت باید بیشتر از حداقل قیمت باشد.' : '';
				if (max) { max.setCustomValidity(error.textContent); max.setAttribute('aria-invalid', String(reversed)); }
				if (submit) submit.disabled = !form.checkValidity();
			};
			form.addEventListener('input', sync); form.addEventListener('change', sync);
			const reset = form.querySelector('.ch-sidebar-reset');
			const applied = [...new FormData(form)].filter(([key, value]) => (isLook ? ['room', 'style', 'color'].includes(key) : key.startsWith('ch_')) && value !== '').length;
			if (reset) reset.hidden = !applied;
			if (form.classList.contains('ch-sidebar-filters')) {
				const heading = document.createElement('div'); heading.className = 'ch-filter-heading';
				const title = document.createElement('strong'); title.textContent = 'فیلتر محصولات';
				const icon = document.createElement('span'); icon.className = 'ch-filter-heading-icon'; icon.setAttribute('aria-hidden', 'true');
				icon.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M4 7h16M4 17h16"/><circle cx="9" cy="7" r="3" fill="white"/><circle cx="15" cy="17" r="3" fill="white"/></svg>';
				heading.append(icon, title); if (!isLook) form.prepend(heading);
				const toggle = document.createElement('button');
				toggle.type = 'button'; toggle.className = 'ch-filter-toggle';
				toggle.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 17h16"/><circle cx="9" cy="7" r="3" fill="white"/><circle cx="15" cy="17" r="3" fill="white"/></svg><span>فیلتر محصولات</span>';
				toggle.querySelector('span').textContent = filterTitle;
				if (applied) {
					const badge = document.createElement('span'); badge.className = 'ch-filter-badge'; badge.textContent = applied.toLocaleString('fa-IR'); toggle.append(badge);
					toggle.classList.add('has-filters'); toggle.setAttribute('aria-label', `${filterTitle}، ${applied.toLocaleString('fa-IR')} فیلتر فعال`);
				}
				form.id ||= `ch-catalog-filter-form-${index}`;
				const slot = form.parentElement;
				const sidebar = form.closest('.ch-catalog-sidebar') || slot;
				const tools = isLook ? sidebar.closest('.ch-look-browse')?.querySelector('.ch-look-tools') : sidebar.closest('.ch-catalog-layout')?.querySelector('.ch-catalog-tools');
				if (!tools) return;
				tools.prepend(toggle);
				const dialog = document.createElement('dialog'); dialog.className = 'ch-filter-dialog'; dialog.id = `${form.id}-dialog`;
				const dialogHeading = document.createElement('div'); dialogHeading.className = 'ch-filter-dialog-heading';
				const dialogTitle = document.createElement('h2'); dialogTitle.id = `${dialog.id}-title`; dialogTitle.textContent = 'فیلتر محصولات';
				const close = document.createElement('button'); close.type = 'button'; close.className = 'ch-filter-close'; close.textContent = '×'; close.setAttribute('aria-label', 'بستن فیلتر محصولات');
				dialogTitle.textContent = filterTitle; close.setAttribute('aria-label', `بستن ${filterTitle}`);
				dialogHeading.append(dialogTitle, close); dialog.append(dialogHeading); document.body.append(dialog);
				dialog.setAttribute('aria-labelledby', dialogTitle.id);
				toggle.setAttribute('aria-controls', dialog.id); toggle.setAttribute('aria-haspopup', 'dialog'); toggle.setAttribute('aria-expanded', 'false');
				const compact = window.matchMedia('(max-width: 1024px)');
				const closeDialog = () => dialog.close();
				toggle.addEventListener('click', () => { dialog.showModal(); toggle.setAttribute('aria-expanded', 'true'); document.documentElement.classList.add('ch-filter-modal-open'); close.focus(); });
				close.addEventListener('click', closeDialog);
				dialog.addEventListener('keydown', event => { if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); closeDialog(); } });
				dialog.addEventListener('click', event => { if (event.target === dialog) { const box = dialog.getBoundingClientRect(); if (event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom) closeDialog(); } });
				dialog.addEventListener('close', () => { toggle.setAttribute('aria-expanded', 'false'); document.documentElement.classList.remove('ch-filter-modal-open'); if (compact.matches) toggle.focus(); });
				// Keep actions visible before the sidebar reaches its sticky position.
				let frame = 0;
				const fitPanel = () => {
					frame = 0;
					if (compact.matches || isLook) return;
					const top = Math.max(112, sidebar.getBoundingClientRect().top);
					sidebar.style.setProperty('--ch-filter-available-height', Math.max(180, window.innerHeight - top - 16) + 'px');
				};
				const scheduleFit = () => { if (!frame) frame = requestAnimationFrame(fitPanel); };
				if (!isLook) {
					window.addEventListener('scroll', scheduleFit, { passive: true });
					window.addEventListener('resize', scheduleFit);
				}
				const syncLayout = () => {
					if (dialog.open) closeDialog();
					if (compact.matches) dialog.append(form);
					else slot.append(form);
					scheduleFit();
				};
				compact.addEventListener('change', syncLayout); syncLayout();
				if (isLook) document.documentElement.classList.add('ch-look-filters-ready');
			}
			sync();
		});
		enhanceInfiniteListings();
		const article = document.querySelector('.single-post .ch-article-body');
		if (article && !document.querySelector('.ch-guide-toc')) {
			const headings = [...article.querySelectorAll('h2, h3')].filter(h => h.textContent.trim());
			if (headings.length > 1) {
				const layout = document.createElement('div'); layout.className = 'ch-reading-layout'; article.before(layout); layout.append(article);
				const toc = document.createElement('nav'); toc.className = 'ch-guide-toc'; toc.setAttribute('aria-label', 'فهرست مطلب');
				const title = document.createElement('strong'); title.textContent = 'فهرست مطلب'; toc.append(title);
				headings.forEach((h, index) => { if (!h.id) h.id = `guide-section-${index + 1}`; const a = document.createElement('a'); a.href = `#${h.id}`; a.textContent = h.textContent; a.classList.toggle('is-subsection', h.tagName === 'H3'); toc.append(a); });
				layout.append(toc);
				const sync = () => { const current = headings.filter(h => h.getBoundingClientRect().top <= 180).at(-1) || headings[0]; toc.querySelectorAll('a').forEach(a => { if (a.hash === `#${current.id}`) a.setAttribute('aria-current', 'location'); else a.removeAttribute('aria-current'); }); };
				window.addEventListener('scroll', sync, { passive: true }); sync();
			}
		}
		const searchIcon = '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 4 4"/></svg>';
		document.querySelectorAll('.ch-header-search .e-search-submit').forEach(button => { button.innerHTML = searchIcon; button.setAttribute('aria-label', 'جستجو در چیدمون'); });
		const product = document.querySelector('.ch-product-single');
		if (product) {
			// Keep the reviewed offer reachable on phones when its original location is off screen.
			const offer = product.querySelector('.ch-product-purchase .chidemoon-affiliate-cta');
			const purchase = product.querySelector('.ch-product-purchase');
			const summary = product.querySelector('.ch-product-summary');
			const title = summary?.querySelector(':scope > .elementor-widget-woocommerce-product-title, :scope > .elementor-widget-heading');
			if (purchase && title && !document.body.classList.contains('elementor-editor-active')) {
				product.querySelector('.ch-product-layout').classList.add('ch-buy-layout');
				title.after(purchase);
				const looks = purchase.querySelector('.ch-product-looks');
				if (looks) summary.append(looks);
				const compare = purchase.querySelector('.chidemoon-compare-single');
				if (compare) {
					compare.dataset.compareLabel = 'مقایسه';
					compare.dataset.compareSelectedLabel = 'انتخاب شد';
					const label = compare.querySelector('.chidemoon-compare-single__label');
					if (label) label.textContent = compare.getAttribute('aria-pressed') === 'true' ? 'انتخاب شد' : 'مقایسه';
				}
				if (!offer) {
					const stock = purchase.querySelector('.ch-product-stock');
					const amount = purchase.querySelector('.price .woocommerce-Price-amount');
					const actions = purchase.querySelector('.ch-product-offer-actions');
					if (stock && actions && amount) {
						const caption = document.createElement('span');
						caption.textContent = 'آخرین قیمت ثبت‌شده';
						actions.append(caption, amount);
						purchase.querySelector('.elementor-widget-woocommerce-product-price').hidden = true;
						actions.classList.add('ch-last-price');
					}
				}
				const price = offer?.querySelector('.chidemoon-affiliate-cta__price');
				price?.childNodes.forEach(node => {
					if (node.nodeType === Node.TEXT_NODE) node.textContent = node.textContent.replace(/[()]/g, '');
				});
			}
			if (offer && !document.querySelector('.ch-mobile-purchase') && 'IntersectionObserver' in window) {
				const panel = document.createElement('aside');
				panel.className = 'ch-mobile-purchase';
				panel.setAttribute('aria-label', 'خرید محصول');
				panel.hidden = true;
				const link = offer.cloneNode(true);
				link.removeAttribute('id');
				link.className = 'ch-mobile-purchase-link';
				panel.append(link); document.body.append(panel);
				new IntersectionObserver(entries => { panel.hidden = entries[0].isIntersecting; }, { threshold: 0.2 }).observe(offer);
			}

			const sections = [['.ch-product-description', 'معرفی', 'product-intro'], ['.ch-product-context', 'ایده‌ها و راهنماها', 'product-context'], ['.ch-product-facts-widget', 'مشخصات', 'product-specs'], ['.ch-product-tabs-widget', 'دیدگاه‌ها', 'product-reviews']];
			const nav = document.createElement('nav'); nav.className = 'ch-product-section-nav'; nav.setAttribute('aria-label', 'بخش‌های محصول');
			sections.forEach(([selector, label, id]) => { const section = product.querySelector(selector); if (!section || !section.textContent.trim()) return; section.id = id; const link = document.createElement('a'); link.href = `#${id}`; link.textContent = label; nav.append(link); });
			const layout = product.querySelector('.ch-product-layout'); if (layout && nav.children.length) layout.after(nav);
			const header = document.querySelector('header.elementor-location-header');
			const measureSectionNav = () => {
				const headerStyle = header && getComputedStyle(header);
				const pinned = headerStyle && ['sticky', 'fixed'].includes(headerStyle.position);
				const top = pinned ? (parseFloat(headerStyle.top) || 0) + header.offsetHeight : 0;
				const offset = top + nav.offsetHeight + 12;
				// WordPress already reserves scroll padding for the admin bar.
				const scrollPadding = parseFloat(getComputedStyle(document.scrollingElement).scrollPaddingTop) || 0;
				product.style.setProperty('--ch-product-nav-top', `${top}px`);
				product.style.setProperty('--ch-product-section-offset', `${offset}px`);
				product.style.setProperty('--ch-product-section-scroll-margin', `${offset - scrollPadding}px`);
			};
			const sectionNavResize = new ResizeObserver(measureSectionNav);
			sectionNavResize.observe(nav);
			if (header) sectionNavResize.observe(header);
			measureSectionNav();
			const syncSections = () => {
				const links = [...nav.querySelectorAll('a')];
				const offset = parseFloat(product.style.getPropertyValue('--ch-product-section-offset')) || 0;
				const current = links.filter(link => document.getElementById(link.hash.slice(1)).getBoundingClientRect().top <= offset + 2).at(-1) || links[0];
				links.forEach(link => { if (link === current) link.setAttribute('aria-current', 'location'); else link.removeAttribute('aria-current'); });
			};
			window.addEventListener('scroll', syncSections, { passive: true }); syncSections();
		}
	}

	document.addEventListener('DOMContentLoaded', enhanceCatalogSorting, { once: true });
	if (document.readyState !== 'loading') enhanceCatalogSorting();

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', onReady, { once: true });
	} else {
		onReady();
	}
}());
