(() => {
 'use strict';

 function initPhoto(root) {
  const button = root.querySelector('.ch-look-expand');
  const source = root.querySelector('.ch-scene-image');
  if (!button || !source || !window.HTMLDialogElement) return;
  // Keep the photo and pins in one coordinate system when cropping a wide tablet view.
  const figure = source.closest('figure');
  const ratio = Number(source.getAttribute('width')) / Number(source.getAttribute('height'));
  const pins = [...figure.querySelectorAll('.ch-look-pin')];
  if (ratio >= 1.3 && ratio < 1.96 && pins.length && pins.every(pin =>
   Math.abs(parseFloat(pin.style.top) - 50) < 50 * ratio / 1.96 - 7
  )) {
   figure.classList.add('is-wide');
   figure.append(button);
  }
  button.hidden = false;
  button.addEventListener('click', () => {
   const viewer = document.createElement('dialog');
   const pane = document.createElement('div');
   const image = new Image();
   const close = document.createElement('button');
   viewer.className = 'ch-look-viewer';
   viewer.setAttribute('aria-label', root.querySelector('h1').textContent);
   image.alt = source.alt || viewer.getAttribute('aria-label');
   image.sizes = '100vw';
   image.srcset = source.closest('picture')?.querySelector('source')?.srcset || source.srcset;
   image.src = source.currentSrc || source.src;
   close.type = 'button';
   close.textContent = '×';
   close.setAttribute('aria-label', 'بستن تصویر');
   close.addEventListener('click', () => viewer.close());
   image.addEventListener('click', event => {
    const rect = image.getBoundingClientRect();
    const scale = Math.min(rect.width / image.naturalWidth, rect.height / image.naturalHeight);
    const x = .5 + (event.clientX - rect.width / 2) / (image.naturalWidth * scale);
    const y = .5 + (event.clientY - rect.height / 2) / (image.naturalHeight * scale);
    if (!image.classList.toggle('is-zoomed')) return;
    image.sizes = '220vw';
    pane.scrollTo(image.clientWidth * x - pane.clientWidth / 2, image.clientHeight * y - pane.clientHeight / 2);
   });
   pane.append(image);
   viewer.append(pane, close);
   document.body.append(viewer);
   viewer.addEventListener('close', () => viewer.remove(), { once: true });
   viewer.showModal();
  });
 }

 function initList(root) {
  const rail = root.querySelector('.ch-look-rail');
  if (!rail) return;
  const items = [...rail.children];
  const pins = [...root.querySelectorAll('.ch-look-pin')];
  const controls = root.querySelector('.ch-look-arrows');
  const [prev, next] = controls.children;
  const compact = matchMedia('(max-width: 1024px)');
  const motion = matchMedia('(prefers-reduced-motion: reduce)');
  let active = items.find(item => item.classList.contains('is-active')) || items[0];
  let movingTo;
  let timer;

  function mark(item) {
   active = item;
   for (const card of items) {
    const selected = card === active;
    card.classList.toggle('is-active', selected);
    const choose = card.querySelector('.ch-look-choose');
    choose.hidden = compact.matches || selected;
    const summary = card.querySelector('.ch-look-summary');
    summary.tabIndex = choose.hidden ? 0 : -1;
    if (compact.matches) {
     summary.removeAttribute('href');
     summary.setAttribute('role','button');
     summary.setAttribute('aria-pressed',String(selected));
    } else {
     summary.href = card.querySelector('.ch-look-visit').href;
     summary.removeAttribute('role');
     summary.removeAttribute('aria-pressed');
    }
   }
   for (const pin of pins) pin.setAttribute('aria-pressed', String(pin.getAttribute('aria-controls') === item.id));
  }
  function updateArrows() {
   const max = rail.scrollWidth - rail.clientWidth;
   controls.hidden = !compact.matches || max < 2;
   prev.disabled = Math.abs(rail.scrollLeft) < 2;
   next.disabled = Math.abs(rail.scrollLeft) >= max - 2;
  }
  function select(item, smooth = true) {
   if (!item) return;
   mark(item);
   const behavior = smooth && !motion.matches ? 'smooth' : 'instant';
   const rect = item.getBoundingClientRect();
   const bounds = rail.getBoundingClientRect();
   if (compact.matches) {
    movingTo = item;
    rail.scrollBy({ left: rect.right - bounds.right + parseFloat(getComputedStyle(rail).paddingRight), behavior });
    scheduleSync();
   } else if (rect.top < bounds.top || rect.bottom > bounds.bottom) {
    rail.scrollBy({ top: rect.top < bounds.top ? rect.top - bounds.top : rect.bottom - bounds.bottom, behavior });
   }
  }
  function scheduleSync() {
   clearTimeout(timer);
   timer = setTimeout(() => {
    if (!compact.matches) return;
    // At the last snap several cards can be fully visible. Keep the requested pin selected.
    const box = rail.getBoundingClientRect();
    const target = movingTo?.getBoundingClientRect();
    movingTo = null;
    if (target && target.left >= box.left - 1 && target.right <= box.right + 1) return;
    const visible = items.filter(item => {
     const rect = item.getBoundingClientRect();
     return rect.left >= box.left - 1 && rect.right <= box.right + 1;
    });
    const first = next.disabled ? visible.at(-1) : visible[0];
    if (first) mark(first);
   }, 150);
  }
  for (const pin of pins) {
   pin.addEventListener('click', () => select(items.find(item => item.id === pin.getAttribute('aria-controls'))));
  }
  for (const item of items) {
   const summary = item.querySelector('.ch-look-summary');
   const arrow = summary.querySelector(':scope > svg');
   if (arrow) {
    const visit = document.createElement('a');
    visit.className = 'ch-look-open-product';
    visit.href = summary.href;
    visit.setAttribute('aria-label', 'دیدن محصول ' + summary.getAttribute('aria-label'));
    arrow.remove();
    visit.textContent = 'مشاهده محصول';
    summary.after(visit);
   }
   item.addEventListener('click', event => {
    if (!compact.matches || event.target.closest('button, a[href]')) return;
    select(item);
   });
   summary.addEventListener('keydown', event => {
    if (compact.matches && ['Enter',' '].includes(event.key)) {
     event.preventDefault();
     select(item);
    }
   });
   const choose = item.querySelector('.ch-look-choose');
   choose.addEventListener('click', () => {
    select(item);
    item.querySelector('.ch-look-summary').focus({ preventScroll: true });
   });
  }
  // Navigate by the leading edge, even when several cards share the final snap.
  function step(direction) {
   const start = rail.getBoundingClientRect().right - parseFloat(getComputedStyle(rail).paddingRight);
   const nearby = items.filter(item => (start - item.getBoundingClientRect().right) * direction > 2);
   select(direction > 0 ? nearby[0] : nearby.at(-1));
  }
  prev.addEventListener('click', () => step(-1));
  next.addEventListener('click', () => step(1));
  rail.addEventListener('scroll', () => {
   if (!compact.matches) return;
   updateArrows();
   scheduleSync();
  }, { passive: true });
  root.classList.add('is-ready');
  new ResizeObserver(() => {
   select(active, false);
   updateArrows();
  }).observe(rail);
  compact.addEventListener('change', () => mark(active));
  mark(active);
  updateArrows();
 }

 document.querySelectorAll('.ch-look-page').forEach(root => {
  initPhoto(root);
  initList(root);
 });
})();
