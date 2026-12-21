/* Enhance the public Elementor menu and category tree at desktop widths. */
(() => {
 'use strict';
 const config = window.chidemoonDesktopNavigation;
 const desktop = matchMedia('(min-width: 1024px)');
 const sections = ['shop-the-look', 'shop', 'categories', 'comparisons', 'guides'];
 const labels = {
  shop: 'فروشگاه',
  categories: 'دسته‌بندی محصولات',
  comparisons: 'مقایسه کنید',
  'shop-the-look': 'ایده چیدمون',
 };
 const indexLabels = {
  'shop-the-look': 'همه ایده‌های چیدمون',
 };

 function element(tag, className = '', label = '') {
  const node = document.createElement(tag);
  node.className = className;
  if (label) node.textContent = label;
  if (tag === 'button') node.type = 'button';
  return node;
 }

 function link(label, url, className = '') {
  const node = element('a', className, label);
  node.href = url;
  return node;
 }

 function categoryData(list) {
  return [...(list?.children || [])].flatMap(item => {
   const anchor = item.querySelector(':scope > a');
   if (!anchor) return [];
   return [{
    id: [...item.classList].find(name => /^cat-item-\d+$/.test(name))?.slice(9),
    name: anchor.textContent.trim(),
    url: anchor.href,
    icon: anchor.querySelector('.ch-category-icon'),
    children: categoryData(item.querySelector(':scope > ul')),
   }];
  });
 }

 function addCategoryIcon(control, category) {
  if (!category.icon) return;
  const label = element('span', 'ch-discovery-label', category.name);
  control.replaceChildren(category.icon.cloneNode(true), label);
 }

 function subcategories(categories, withIcons = false) {
  const list = element('ul', 'ch-discovery-links');
  for (const category of categories) {
   const item = element('li');
   const anchor = link(category.name, category.url);
   if (withIcons) addCategoryIcon(anchor, category);
   item.append(anchor);
   if (category.children.length) item.append(subcategories(category.children, withIcons));
   list.append(item);
  }
  return list;
 }

 function categoryTabs(categories, panel, prefix, hover, change) {
  const tabs = element('div', 'ch-discovery-tabs');
  tabs.setAttribute('role', 'tablist');
  tabs.setAttribute('aria-label', 'دسته‌های محصولات');
  if (hover) tabs.setAttribute('aria-orientation', 'vertical');
  let active;
  const buttons = categories.map((category, i) => {
   const button = element('button', '', category.name);
   if (hover) addCategoryIcon(button, category);
   button.id = prefix + '-tab-' + i;
   button.setAttribute('role', 'tab');
   button.setAttribute('aria-controls', panel.id);
   button.addEventListener('click', () => {
    if (hover && i === active) change(category);
    else select(i);
   });
   if (hover) button.addEventListener('pointerenter', event => {
    if (event.pointerType === 'mouse' && !panel.querySelector(':focus-visible')) select(i);
   });
   tabs.append(button);
   return button;
  });

  function select(index, focus = false) {
   if (index !== active) {
    active = index;
    buttons.forEach((button, i) => {
     button.tabIndex = i === index ? 0 : -1;
     button.setAttribute('aria-selected', String(i === index));
    });
    panel.setAttribute('aria-labelledby', buttons[index].id);
    change(categories[index]);
   }
   if (focus) buttons[index].focus();
  }

  tabs.addEventListener('keydown', event => {
   const nextKey = hover ? 'ArrowDown' : 'ArrowLeft';
   const previousKey = hover ? 'ArrowUp' : 'ArrowRight';
   if ([nextKey, previousKey, 'Home', 'End'].includes(event.key)) {
    const delta = event.key === nextKey ? 1 : -1;
    const index = event.key === 'Home' ? 0 : event.key === 'End' ? buttons.length - 1 : (active + delta + buttons.length) % buttons.length;
    event.preventDefault();
    select(index, true);
   } else if (hover && event.key === 'ArrowLeft') {
    event.preventDefault();
    panel.querySelector('a')?.focus();
   }
  });
  if (hover) panel.addEventListener('keydown', event => {
   if (event.key === 'ArrowRight' && !event.altKey) {
    event.preventDefault();
    buttons[active].focus();
   }
  });
  select(0);
  return tabs;
 }

 function categoryMenu(categories, id) {
  const view = element('div', 'ch-discovery-menu-categories');
  const panel = element('div', 'ch-discovery-branch');
  panel.id = id + '-branch';
  panel.setAttribute('role', 'tabpanel');
  panel.tabIndex = -1;
  const rail = element('div', 'ch-discovery-rail');
  const tabs = categoryTabs(categories, panel, id, true, show);
  rail.append(tabs, link('همه دسته‌ها', config.categories, 'ch-discovery-index'));
  view.append(rail, panel);
  return view;

  function show(category) {
   const groups = element('ul', 'ch-discovery-groups');
   const footer = element('div', 'ch-discovery-menu-footer');
   for (const group of category.children.length ? category.children : [category]) {
    const item = element('li', 'ch-discovery-group');
    const heading = element('div', 'ch-discovery-group-title');
    const title = link(group.name, group.url);
    addCategoryIcon(title, group);
    heading.append(title);
    item.append(heading);
    if (group.children.length) item.append(subcategories(group.children, true));
    groups.append(item);
   }
   footer.append(link('همه محصولات ' + category.name, category.url, 'ch-discovery-index'));
   if (panel.contains(document.activeElement)) panel.focus({ preventScroll: true });
   panel.replaceChildren(groups, footer);
  }
 }

 function categoryPage(categories, id, tree) {
  const view = element('div', 'ch-discovery-page');
  const panel = element('div', 'ch-discovery-branch');
  panel.id = id + '-branch';
  panel.setAttribute('role', 'tabpanel');
  const footer = element('div', 'ch-discovery-branch-footer');

  const tabs = categoryTabs(categories, panel, id, false, category => {
   const groups = element('ul', 'ch-discovery-groups');
   for (const group of category.children.length ? category.children : [category]) {
    const item = element('li', 'ch-discovery-group');
    const heading = element('h2', 'ch-discovery-group-title');
    const title = link(group.name, group.url, 'ch-discovery-card-link');
    heading.append(title);
    const media = element('span', 'ch-discovery-media');
    const image = tree.querySelector('template[data-category-media="' + group.id + '"]');
    const thumbnail = image?.content.querySelector('img') ||
     tree.querySelector('template[data-category-samples="' + group.id + '"]')?.content.querySelector('img');
    if (thumbnail) {
     const photo = thumbnail.cloneNode(true);
     photo.alt = '';
     if (group.icon) photo.addEventListener('error', () => media.replaceChildren(group.icon.cloneNode(true)), { once: true });
     media.append(photo);
    } else if (group.icon) {
     media.append(group.icon.cloneNode(true));
    }
    media.setAttribute('aria-hidden', 'true');
    title.replaceChildren(media, element('span', 'ch-discovery-card-name', group.name));
    item.append(heading);
    if (group.children.length) item.append(subcategories(group.children));
    groups.append(item);
   }
   const currentLink = link('همه محصولات ' + category.name, category.url, 'ch-discovery-index');
   footer.replaceChildren(currentLink);
   panel.replaceChildren(groups, footer);
  });
  view.append(tabs, panel);
  return view;
 }

 function mobileCategories(categories) {
  const view = element('nav', 'ch-category-list');
  view.setAttribute('aria-label', 'دسته‌بندی محصولات');
  const search = element('input');
  search.type = 'search';
  search.placeholder = 'جست‌وجو در دسته‌ها';
  search.setAttribute('aria-label', search.placeholder);
  const list = element('div');
  view.append(search, list);
  const key = text => text.replace(/ي/g,'ی').replace(/ك/g,'ک').replace(/[\s‌،]+/g,'');
  const flatten = items => items.flatMap(item => [item, ...flatten(item.children)]);
  function render(items, parent, back) {
   list.replaceChildren();
   if (parent) {
    const button = element('button', 'ch-category-back', 'بازگشت');
    button.onclick = back;
    list.append(button, link('همه محصولات ' + parent.name, parent.url, 'ch-category-all'));
   }
   items.forEach((item, index) => {
    if (!item.children.length) {
     list.append(link(item.name, item.url, 'ch-category-row'));
     return;
    }
    const button = element('button', 'ch-category-row', item.name);
    button.onclick = () => {
     render(item.children, item, () => {
      render(items, parent, back);
      list.querySelectorAll('.ch-category-row')[index].focus();
     });
     list.firstChild.focus();
     view.scrollIntoView({block:'nearest'});
    };
    list.append(button);
   });
  }
  render(categories);
  search.addEventListener('input', () => {
   const term = key(search.value);
   const matches = term ? flatten(categories).filter(item => key(item.name).includes(term)) : categories;
   render(matches);
   if (!matches.length) list.append(element('p', '', 'دسته‌ای پیدا نشد.'));
  });
  return view;
 }

 function enhancePage(tree) {
  if (!tree || menuKey(location.href) !== 'categories') return;
  const categories = categoryData(tree.querySelector(':scope > ul'));
  if (!categories.some(category => category.children.length)) return;
  tree.after(mobileCategories(categories), categoryPage(categories, 'ch-page-categories', tree));
  tree.classList.add('ch-discovery-source');

  const page = tree.closest('main.ch-main');
  const heading = page?.querySelector(':scope > .elementor-widget-heading:has(h1)');
  if (heading) {
   const row = element('div', 'ch-discovery-page-heading');
   heading.before(row);
   row.append(heading, link('همه محصولات', config.shop, 'ch-discovery-index'));
  }
  page?.classList.add('ch-discovery-page-layout');
 }

 function menuKey(url) {
  const home = new URL(config.home).pathname.replace(/\/$/, '');
  return new URL(url).pathname.slice(home.length).split('/').filter(Boolean).join('/');
 }

 function enhanceHeader(header, sequence, pageTree) {
  const source = header.querySelector('.ch-mega-nav');
  const original = source?.querySelector('.e-n-menu-heading');
  if (!original) return;
  const items = [...original.querySelectorAll(':scope > li > .e-n-menu-title a[href]')].map(anchor => {
   const item = anchor.closest('li');
   return { anchor, item, key: menuKey(anchor.href) };
  });
  if (!items.some(({ key }) => sections.includes(key))) return;

  const nav = element('nav', 'ch-desktop-nav');
  nav.setAttribute('aria-label', 'منوی اصلی دسکتاپ');
  const list = element('ul', 'ch-desktop-nav-list');
  nav.append(list);
  let open = null;
  let timer;

  function close(restoreFocus = false) {
   clearTimeout(timer);
   if (!open) return;
   const { button, pane } = open;
   open = null;
   pane.hidden = true;
   button.setAttribute('aria-expanded', 'false');
   if (restoreFocus) button.focus();
  }

  function position(button, pane) {
   const box = button.getBoundingClientRect();
   const headerBox = header.getBoundingClientRect();
   const viewport = document.documentElement.clientWidth;
   const end = Math.min(viewport - 24, Math.max(box.right, pane.offsetWidth + 24));
   pane.style.setProperty('--ch-nav-inset', Math.max(24, viewport - end) + 'px');
   pane.style.setProperty('--ch-nav-top', Math.max(0, headerBox.bottom) + 'px');
  }

  function show(entry) {
   clearTimeout(timer);
   if (open !== entry) {
    close();
    open = entry;
    entry.pane.hidden = false;
    entry.button.setAttribute('aria-expanded', 'true');
   }
   position(entry.button, entry.pane);
  }

  const ordered = [...items].sort((a, b) => {
   const rank = key => sections.includes(key) ? sections.indexOf(key) : sections.length;
   return rank(a.key) - rank(b.key);
  });
  for (const [i, { anchor, item, key }] of ordered.entries()) {
   const row = element('li');
   const label = labels[key] || anchor.textContent.trim();
   const directOnly = ['comparisons', 'product-comparison', 'guides'].includes(key);
   if (directOnly) {
    item.querySelector('.e-n-menu-dropdown-icon')?.remove();
    item.querySelector('.e-n-menu-content')?.remove();
    for (const attribute of ['aria-expanded', 'aria-controls', 'aria-haspopup']) anchor.removeAttribute(attribute);
   }
   const id = 'ch-desktop-menu-' + sequence + '-' + i;
   const tree = item.querySelector('.ch-category-tree > ul');
   let categories = categoryData(tree);
   if (key === 'categories' && !categories.some(category => category.children.length) && pageTree) {
    categories = categoryData(pageTree.querySelector(':scope > ul'));
   }
   const hasHierarchy = categories.some(category => category.children.length);
   const routes = config.panels[key];
   const nativeMenu = item.querySelector('.e-n-menu-content');
   const existing = nativeMenu?.querySelector('a[href]');
   if (directOnly || (!categories.length && !routes && !existing)) {
    const direct = link(label, anchor.href, 'ch-desktop-trigger');
    if (anchor.target) direct.target = anchor.target;
    if (anchor.rel) direct.rel = anchor.rel;
    if (anchor.getAttribute('aria-current')) direct.setAttribute('aria-current', anchor.getAttribute('aria-current'));
    row.append(direct);
    list.append(row);
    continue;
   }

   const button = element('button', 'ch-desktop-trigger', label);
   const pane = element('div', 'ch-desktop-pane');
   button.setAttribute('aria-expanded', 'false');
   button.setAttribute('aria-controls', id);
   if (key === menuKey(location.href)) button.setAttribute('aria-current', 'page');
   pane.id = id;
   pane.hidden = true;
   if (hasHierarchy) {
    pane.append(categoryMenu(categories, id));
   } else {
    const links = element('ul', 'ch-desktop-simple');
    const entries = new Map();
    const icons = new Map();
    if (key === 'shop-the-look') entries.set(anchor.href, indexLabels[key]);
    for (const [name, url] of routes || []) entries.set(url, name);
    if (!tree) nativeMenu?.querySelectorAll('a[href]').forEach(node => {
     if (!entries.has(node.href)) entries.set(node.href, node.textContent.trim());
     const icon = node.querySelector('.ch-look-menu-icon');
     if (icon) icons.set(node.href, icon);
    });
    if (!entries.has(anchor.href)) entries.set(anchor.href, key === 'categories' ? 'همه دسته‌ها' : indexLabels[key] || label);
    entries.forEach((name, url) => {
     if (!name) return;
     const item = element('li');
     const destination = link(name, url, url === anchor.href ? 'ch-discovery-index' : '');
     const icon = icons.get(url);
     if (icon) destination.prepend(icon.cloneNode(true));
     item.append(destination);
     links.append(item);
    });
    pane.append(links);
   }
   const entry = { button, pane };
   let pinned = false;
   button.addEventListener('click', event => {
    if (open === entry && (pinned || event.detail === 0)) {
     close();
     return;
    }
    show(entry);
    pinned = true;
   });
   row.addEventListener('pointerenter', event => {
    if (event.pointerType !== 'mouse') return;
    clearTimeout(timer);
    if (open === entry || (open && open.pane.contains(document.activeElement))) return;
    pinned = false;
    timer = setTimeout(() => show(entry), 100);
   });
   row.addEventListener('pointerleave', event => {
    if (event.pointerType !== 'mouse') return;
    clearTimeout(timer);
    if (open === entry && !pinned && !pane.contains(document.activeElement)) timer = setTimeout(() => close(), 180);
   });
   button.addEventListener('keydown', event => {
    if (event.key !== 'ArrowDown') return;
    event.preventDefault();
    show(entry);
    pinned = true;
    pane.querySelector('button[tabindex="0"], a')?.focus();
   });
   row.append(button, pane);
   list.append(row);
  }

  document.addEventListener('keydown', event => {
   if (event.key === 'Escape' && open) {
    event.preventDefault();
    event.stopPropagation();
    close(nav.contains(document.activeElement));
   }
  });
  document.addEventListener('pointerdown', event => {
   if (!nav.contains(event.target)) close();
  });
  nav.addEventListener('focusout', event => {
   if (open && !open.button.parentElement.contains(event.relatedTarget)) close();
  });
  desktop.addEventListener('change', () => close());
  window.addEventListener('resize', () => { if (open) position(open.button, open.pane); }, { passive: true });
  source.after(nav);
  source.classList.add('ch-desktop-nav-source');
  header.classList.add('ch-desktop-nav-ready');
 }

 function drawerMenu(categories) {
  const menu = element('nav', 'ch-drawer-menu');
  menu.setAttribute('aria-label', 'دسته‌بندی محصولات');
  function branch(item) {
   if (!item.children.length) return link(item.name, item.url);
   const group = element('details');
   group.append(element('summary', '', item.name), link('همه محصولات ' + item.name, item.url));
   group.append(...item.children.map(branch));
   return group;
  }
  menu.append(...categories.map(branch));
  return menu;
 }

 function installCategorySheet() {
  const phone = matchMedia('(max-width:767px)');
  const sheet = element('dialog', 'ch-category-sheet');
  sheet.autofocus = true;
  sheet.setAttribute('aria-label', 'دسته‌بندی‌ها');
  const bar = element('div', 'ch-sheet-bar');
  const close = element('button', '', '×');
  close.setAttribute('aria-label', 'بستن');
  close.onclick = () => sheet.close();
  const logo = document.querySelector('.ch-header img[src*="wordmark"]');
  bar.append(close, logo?.cloneNode(true) || element('strong', '', 'چیدمون'));
  sheet.onclick = e => {
   if (e.target === sheet && e.clientX < sheet.getBoundingClientRect().left) sheet.close();
  };
  phone.addEventListener('change', () => sheet.close());
  document.addEventListener('click', event => {
   if (!phone.matches || !sheet.showModal) return;
   const trigger = event.target.closest('.ch-mobile-bottom-nav [data-category-trigger], a[href*="/categories/"]');
   if (!trigger || event.ctrlKey || event.metaKey || (trigger.href && menuKey(trigger.href) !== 'categories')) return;
   const categories = categoryData(document.querySelector('.ch-category-tree > ul'));
   if (!categories.length) return;
   event.preventDefault();
   event.stopImmediatePropagation();
   sheet.replaceChildren(bar, drawerMenu(categories));
   document.body.append(sheet);
   sheet.showModal();
  }, true);
 }

 function start() {
  if (!config || document.body.classList.contains('elementor-editor-active') || new URLSearchParams(location.search).has('elementor-preview')) return;
  const pageTree = document.querySelector('main .ch-category-tree');
  enhancePage(pageTree);
  installCategorySheet();
  document.querySelectorAll('.ch-header').forEach((header, i) => enhanceHeader(header, i, pageTree));
 }
 if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
 else start();
})();
