(() => {
 'use strict';
 const config = window.chFeedback;
 if (!config) return;
 let visitor;
 try {
  visitor = localStorage.getItem('ch-look-visitor') || crypto.randomUUID();
  localStorage.setItem('ch-look-visitor', visitor);
 } catch { visitor = crypto.randomUUID(); }
 const icons = {
  up:'M7 10v11H3V10h4l5-8q4 0 2 7h5q3 0 2 4l-2 6q-.5 2-3 2H7',
  comments:'M5 18Q2 16 2 11Q2 3 12 3T22 11Q22 19 12 19H9L4 22Z',
  views:'M2 12Q12 -3 22 12Q12 27 2 12ZM15 12a3 3 0 1 1-6 0 3 3 0 1 1 6 0'
 };
 const actions = [['up','پسندیدم',1],['down','نپسندیدم',-1],['comments','دیدگاه‌ها'],['views','بازدید']];
 const counts = new Map(), pending = new Set(), format = new Intl.NumberFormat('fa-IR');
 const rows = id => document.querySelectorAll('.ch-feedback[data-id="'+id+'"]');
 function render(id) {
  const values = counts.get(id);
  if (!values) return;
  rows(id).forEach(row => {
   actions.forEach(([key,label,vote]) => {
    const control = row.querySelector('[data-action="'+key+'"]');
    const value = format.format(Number(values[key]) + (key === 'views' ? 100 : 0));
    control.querySelector('b').textContent = value;
    control.setAttribute('aria-label', label+'، '+value);
    if (key === 'views') {
     control.title = 'پایهٔ ۱۰۰ + ' + format.format(values.views) + ' بازدید ثبت‌شده';
     control.setAttribute('aria-label', control.title);
    }
    if (vote) {
     control.disabled = pending.has(id);
     control.setAttribute('aria-pressed',String(values.mine === vote));
    }
   });
  });
 }
 async function request(ids,vote) {
  const response = await fetch(config.endpoint,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({ids,visitor,vote})});
  if (!response.ok) throw Error();
  const data = await response.json();
  for (const id of ids) {
   if (!data[id] || (pending.has(id) && vote === undefined)) continue;
   counts.set(id,data[id]);
   render(id);
  }
 }
 async function choose(id,vote,row) {
  if (pending.has(id)) return;
  pending.add(id);
  const message = row.querySelector('small');
  message.textContent = '';
  try {
   render(id);
   await request([id],counts.get(id)?.mine === vote ? 0 : vote);
  } catch { message.textContent = 'ثبت نشد. دوباره تلاش کنید.'; }
  finally { pending.delete(id); render(id); }
 }
 function mount(host,id,url,detail=false) {
  if (!host || !id || host.querySelector(':scope > .ch-feedback')) return;
  const row = document.createElement('div');
  row.className = 'ch-feedback';
  row.dataset.id = id;
  for (const [key,label,vote] of actions) {
   const el = document.createElement(vote ? 'button' : key==='comments' ? 'a' : 'span');
   el.dataset.action = key;
   el.title = label;
   el.setAttribute('aria-label',label);
   el.innerHTML = '<svg aria-hidden="true" viewBox="0 0 24 24"><path d="'+(icons[key] || icons.up)+'"/></svg><b>–</b>';
   if (vote) {
    el.type='button';
    el.onclick = e => { e.stopPropagation(); choose(id,vote,row); };
   } else if (key==='comments') {
    el.href = url.split('#')[0]+'#respond';
    if (detail) el.onclick = e => {
     const form = document.querySelector('#respond');
     if (!form) return;
     e.preventDefault();
     form.querySelector('button[aria-expanded="false"]')?.click();
     form.scrollIntoView({block:'center'});
     form.querySelector('input[name=author]')?.focus({preventScroll:true});
    };
   }
   row.append(el);
  }
  const msg = document.createElement('small');
  msg.setAttribute('role','status');
  row.append(msg);
  host.append(row);
  return id;
 }
 function init() {
  const ids = new Set();
  if (config.id) ids.add(mount(document.querySelector('.ch-look-detail .ch-look-figure'),config.id,location.href,true));
  document.querySelectorAll('.ch-home-look-card[data-look-id],.ch-look-gallery-scene[data-look-id]').forEach(card=>{
   if (card.closest('.ch-home-look-mosaic')) return;
   const link = card.querySelector('a[href*="/looks/"]');
   if (link) ids.add(mount(card, Number(card.dataset.lookId),link.href));
  });
  document.querySelectorAll('.ch-look-grid > a[data-related-look]').forEach(link=>{
   const wrap=document.createElement('div');
   wrap.style.minWidth='0';
   link.before(wrap);
   wrap.append(link);
   ids.add(mount(wrap,Number(link.dataset.relatedLook),link.href));
  });
  ids.delete(undefined);
  const list = [...ids];
  for (let i=0;i<list.length;i+=40) request(list.slice(i,i+40)).catch(()=>{});
 }
 init();
 if (config.id && document.querySelector('.ch-look-figure') && window.chLookViewsEndpoint) {
  fetch(window.chLookViewsEndpoint, {
   method:'POST', headers:{'Content-Type':'application/json'},
   body:JSON.stringify({id:config.id,visitor})
  }).then(r=>r.json()).then(data=>{
   const state = counts.get(config.id);
   if (state && data.counts?.[config.id] !== undefined) {
    state.views = Number(data.counts[config.id]);
    render(config.id);
   }
  }).catch(()=>{});
 }
 let timer;
 new MutationObserver(records=>{
  if (records.some(r=>[...r.addedNodes].some(n=>n.nodeType===1 && (n.matches('[data-look-id]') || n.querySelector('[data-look-id]'))))) {
   clearTimeout(timer);
   timer=setTimeout(init,100);
  }
 }).observe(document.body,{subtree:true,childList:true});
})();
