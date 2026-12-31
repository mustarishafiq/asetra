/* Asetra: pop-up, tapisan, troli, pemilih orang dan pengimbas. Tiada pustaka luar kecuali pembaca QR yang dimuat bila perlu. */
const $ = (s, r = document) => r.querySelector(s), $$ = (s, r = document) => [...r.querySelectorAll(s)];
const SAY = (() => { try { return JSON.parse($('#say').content.textContent); } catch { return {}; } })();
const pop = $('#pop'), csrf = () => $('meta[name=csrf]').content;
const rm = s => 'RM' + (s / 100).toLocaleString('en-MY', { minimumFractionDigits: s % 100 ? 2 : 0, maximumFractionDigits: 2 });
const later = (fn, ms) => { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); }; };

/* ---------- makluman ---------- */
let gone;
const toast = (text, bad) => {
  let t = $('#toast');
  if (text) { t?.remove(); t = document.createElement('div'); t.id = 'toast'; t.setAttribute('role', bad ? 'alert' : 'status'); if (bad) t.className = 'no'; t.textContent = text; (pop?.open ? pop : document.body).append(t); }
  clearTimeout(gone); if (t) gone = setTimeout(() => t.remove(), 4500);
};
toast();

/* ---------- pop-up ---------- */
let from, stop;
const html = async (url, o = {}) => {
  const r = await fetch(url, { ...o, headers: { 'X-Pop': 1, 'X-Requested-With': 'XMLHttpRequest', ...o.headers } });
  if (r.status === 401 || r.status === 419 || r.redirected && new URL(r.url).pathname === '/login') { location.reload(); return new Promise(() => {}); }
  if (!r.ok) throw new Error(r.status);
  return r.text();
};
const fill = t => { stop?.(); pop.innerHTML = t; ready(pop); };
const open = async (url, el) => {
  el?.setAttribute('aria-busy', true);
  try {
    fill(await html(url));
    pop.dataset.url = url;
    if (!pop.open) { from = el; pop.classList.remove('out'); pop.showModal(); history.pushState({ pop: 1 }, ''); }
    $('.bd', pop)?.scrollTo(0, 0);
  } catch { toast(SAY.fail, true); } finally { el?.removeAttribute('aria-busy'); }
};
const shut = () => {
  if (!pop?.open) return;
  stop?.(); stop = null; pop.classList.add('out');
  const end = () => { pop.close(); pop.classList.remove('out'); pop.innerHTML = ''; from?.isConnected && from.focus({ preventScroll: true }); };
  matchMedia('(prefers-reduced-motion: reduce)').matches ? end() : setTimeout(end, 170);
};
// Butang kembali telefon menutup panel, bukan keluar dari halaman.
addEventListener('popstate', shut);
const leave = () => history.state?.pop ? history.back() : shut();
pop?.addEventListener('cancel', e => { e.preventDefault(); leave(); });
pop?.addEventListener('mousedown', e => { const b = pop.getBoundingClientRect(); if (e.target === pop && (e.clientY < b.top || e.clientY > b.bottom || e.clientX < b.left || e.clientX > b.right)) leave(); });

/* ---------- klik ---------- */
document.addEventListener('click', async e => {
  const a = e.target.closest('a[data-pop]');
  if (a && !e.ctrlKey && !e.metaKey && !e.shiftKey) { e.preventDefault(); return open(a.href, a); }
  const b = e.target.closest('button'); if (!b) return;
  if (b.matches('[data-close]')) return leave();
  // Tindakan yang susah dipulihkan perlu ditekan dua kali.
  if (b.dataset.sure !== undefined && !b.classList.contains('sure')) {
    e.preventDefault(); const s = $('span', b), old = s.textContent; b.classList.add('sure'); s.textContent = b.dataset.sure || SAY.sure;
    return void setTimeout(() => { if (b.isConnected) { b.classList.remove('sure'); s.textContent = old; } }, 4000);
  }
  if (b.dataset.copy !== undefined) { await navigator.clipboard?.writeText(b.dataset.copy).catch(() => {}); const s = $('span', b); if (s) { const o = s.textContent; s.textContent = b.dataset.done || SAY.copied; setTimeout(() => s.textContent = o, 1800); } else toast(SAY.copied); return; }
  if (b.matches('[data-print]')) return print();
  if (b.matches('[data-dark]')) return dark(b);
  if (b.dataset.tab) return tab(b);
  if (b.dataset.by) { const i = $('input', b.parentElement); i.value = Math.max(+i.min || 0, Math.min(+i.max || 1e6, (+i.value || 0) + +b.dataset.by)); i.dispatchEvent(new Event('input', { bubbles: true })); }
});
const dark = async b => {
  const on = document.documentElement.classList.toggle('dk'), f = new FormData(); f.append('dark', on ? 1 : 0);
  $$('[data-dark]').forEach(x => { x.setAttribute('aria-pressed', on); x.type === 'checkbox' && (x.checked = on); });
  $('meta[name=theme-color]').content = on ? '#0F1524' : '#EDF1FB';
  await fetch('/account/theme', { method: 'POST', body: f, headers: { 'X-CSRF-TOKEN': csrf(), Accept: 'application/json' } }).catch(() => {});
};
const tab = b => { const box = b.closest('[data-tabs]'); $$('[data-tab]', box).forEach(x => x.setAttribute('aria-selected', x === b)); $$('[data-pane]', box).forEach(p => p.hidden = p.dataset.pane !== b.dataset.tab); };

/* ---------- borang ---------- */
const clear = f => { $$('.err', f).forEach(x => x.remove()); $$('.bad', f).forEach(x => x.classList.remove('bad')); };
const wrong = (f, errs) => {
  clear(f); let first;
  for (const [k, [m]] of Object.entries(errs)) {
    const n = k.replace(/\.(\w+)/g, '[$1]'), i = $(`[name="${n}"], [name="${n}[]"], [name="${k.split('.')[0]}[]"]`, f), box = i?.closest('.f, [data-who], [data-err]'), p = document.createElement('span');
    p.className = 'err'; p.setAttribute('role', 'alert'); p.textContent = m;
    if (box) { box.classList.add('bad'); box.append(p); } else { (f.matches('.pop') || f.closest('.pop') ? $('.bd', f.closest('.pop') || f) : f).append(p); }
    first ??= box ? (i.type === 'hidden' ? p : i) : p;
  }
  first?.scrollIntoView({ block: 'center', behavior: 'smooth' }); first?.focus?.({ preventScroll: true });
};
document.addEventListener('submit', async e => {
  const f = e.target, by = e.submitter;
  if (f.matches('[data-filter]')) { e.preventDefault(); return; }
  if (f.method !== 'post' || f.matches('[data-plain]') || !pop && !f.dataset.ajax) return;
  if (f.action.includes('/language/') || f.closest('.au')) return;
  e.preventDefault();
  if (f.dataset.busy) return;
  f.dataset.busy = 1; by?.setAttribute('aria-busy', true);
  try {
    const d = new FormData(f); if (by?.name) d.append(by.name, by.value);
    const r = await fetch(by?.getAttribute('formaction') || f.action, { method: 'POST', body: d, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() } }), j = await r.json().catch(() => ({}));
    if (r.status === 422 && j.errors) return wrong(f, j.errors);
    if (r.status === 419 || r.status === 401) return toast(SAY.old, true);
    if (!r.ok) return toast(j.message || SAY.fail, true);
    if (f.dataset.done === 'cart') sessionStorage.removeItem(KEY());
    const u = new URL(j.go || location.href, location.href);
    history.state?.pop && history.replaceState({}, '');
    // Alamat sama tak dimuat semula oleh browser kalau hanya ditukar.
    u.href === location.href ? location.reload() : location.assign(u);
    await new Promise(() => {});
  } catch { toast(SAY.fail, true); } finally { delete f.dataset.busy; by?.removeAttribute('aria-busy'); }
});

/* ---------- tapisan senarai ---------- */
let turn = 0;
const list = async (url, keep) => {
  const n = ++turn, box = $('#list'); box.classList.add('busy');
  try {
    const t = new DOMParser().parseFromString(await html(url, { headers: { 'X-Pop': '' } }), 'text/html');
    if (n !== turn) return;
    const next = $('#list', t); box.replaceWith(next); ready(next); $$('[data-sync]').forEach(x => { const y = $(`[data-sync="${x.dataset.sync}"]`, t); y && x.replaceWith(y); });
    history.replaceState(history.state, '', url); keep || scrollTo({ top: 0, behavior: 'smooth' });
  } catch { if (n === turn) { box.classList.remove('busy'); toast(SAY.fail, true); } }
};
const filter = f => { const q = new URLSearchParams([...new FormData(f)].filter(([, v]) => v !== '')); list(location.pathname + (q.size ? '?' + q : ''), true); };
const soon = later(filter, 260);
document.addEventListener('input', e => { const f = e.target.closest('[data-filter]'); if (f && e.target.type === 'search') soon(f); });
document.addEventListener('change', e => { const f = e.target.closest('[data-filter]'); if (f && (e.target.tagName === 'SELECT' || e.target.type === 'date' && e.target.value)) filter(f); });
document.addEventListener('click', e => { const a = e.target.closest('#list .pg a, a[data-list]'); if (a && !e.ctrlKey && !e.metaKey) { e.preventDefault(); list(a.href); } });

/* ---------- troli alat tulis ---------- */
const KEY = () => 'cart-' + ($('[data-cart]')?.dataset.cart || $('[data-take]')?.dataset.take);
const cart = () => { try { return JSON.parse(sessionStorage.getItem(KEY())) || {}; } catch { return {}; } };
const save = c => { try { sessionStorage.setItem(KEY(), JSON.stringify(c)); } catch {} };
const paint = () => {
  const bar = $('[data-cart]'); if (!bar) return;
  const c = cart(), ids = Object.keys(c);
  $$('[data-item]').forEach(i => { const x = $('input', i); if (x && document.activeElement !== x) x.value = c[i.dataset.item]?.[0] || 0; });
  bar.hidden = !ids.length; if (!ids.length) return;
  $('[data-count]', bar).textContent = ids.length === 1 ? SAY.item : SAY.items.replace(':n', ids.length);
  $('[data-total]', bar).textContent = rm(ids.reduce((t, i) => t + c[i][0] * c[i][1], 0));
  const q = new URLSearchParams({ at: bar.dataset.cart }); ids.forEach(i => q.append(`items[${i}]`, c[i][0])); $('a', bar).href = bar.dataset.to + '?' + q;
};
const put = (id, n, price) => { const c = cart(); n > 0 ? c[id] = [n, price] : delete c[id]; save(c); paint(); };
document.addEventListener('input', e => {
  const i = e.target.closest('[data-item]'); if (!i || e.target.type !== 'number') return;
  if (+e.target.value > +e.target.max) e.target.value = e.target.max;
  put(i.dataset.item, Math.floor(+e.target.value) || 0, +i.dataset.price);
});
document.addEventListener('click', e => { if (e.target.closest('[data-empty]')) { sessionStorage.removeItem(KEY()); paint(); } });

/* ---------- sedia: dipanggil untuk halaman dan setiap isi baru ---------- */
function ready(root) {
  $$('[data-who]', root).forEach(who);
  $$('[data-take]', root).forEach(f => {
    const sum = () => { let t = 0; $$('[data-line]', f).forEach(l => { const n = +$('input', l).value || 0; t += n * l.dataset.price; put(l.dataset.line, n, +l.dataset.price); }); $('[data-sum]', f).textContent = rm(t); needs(f, t); };
    $$('[data-line] input', f).forEach(i => i.addEventListener('input', () => { if (+i.value > +i.max) i.value = i.max; sum(); }));
  });
  $$('[data-cycle]', root).forEach(c => c.addEventListener('change', () => { const v = $('input:checked', c).value; $$('[data-cy]', c.closest('form')).forEach(x => x.hidden = x.dataset.cy !== v); }));
  $$('[data-days]', root).forEach(box => {
    const d = $('input[type=date]', box), row = d.closest('.f');
    box.addEventListener('change', e => { if (e.target.name !== 'days') return; const n = e.target.value; $('[name=keep]', box).value = n === 'keep' ? 1 : 0; row.hidden = n === 'keep'; if (+n) { const t = new Date(); t.setDate(t.getDate() + +n); d.value = new Date(t - t.getTimezoneOffset() * 6e4).toISOString().slice(0, 10); } });
    d.addEventListener('input', () => $$('[name=days]', box).forEach(x => x.checked = false));
  });
  $$('[data-rule]', root).forEach(rule);
  $$('[data-shelf]', root).forEach(s => { const go = () => $$('[data-for]', s.closest('form')).forEach(x => { const on = x.dataset.for === s.value; x.hidden = !on; $$('input', x).forEach((i, k) => { i.disabled = !on; if (on && !k && !$$('input', x).some(y => y.checked)) i.checked = true; }); }); s.addEventListener('change', go); go(); });
  // Medan kunci ikut gateway yang dipilih.
  $$('[data-kinds]', root).forEach(k => { const go = () => { const v = $('input:checked', k)?.value; $$('[data-for]', k.closest('form')).forEach(x => { x.hidden = x.dataset.for !== v; $$('input', x).forEach(i => i.disabled = x.hidden); }); }; k.addEventListener('change', go); go(); });
  $$('[data-scan]', root).forEach(scan);
  $$('[data-reveal]', root).forEach(b => b.addEventListener('click', async () => {
    const out = $('[data-key]', b.closest('.key')); if (out.dataset.full) { out.textContent = out.dataset.mask; delete out.dataset.full; return; }
    try { const r = await fetch(b.dataset.reveal, { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf(), Accept: 'application/json' } }), j = await r.json(); if (!r.ok) throw 0; out.dataset.mask = out.textContent; out.textContent = out.dataset.full = j.key; if (b.dataset.copyit !== undefined) { await navigator.clipboard?.writeText(j.key).catch(() => {}); toast(SAY.copied); } } catch { toast(SAY.fail, true); }
  }));
  $$('[data-file]', root).forEach(i => i.addEventListener('change', () => { const f = i.files[0], t = $(i.dataset.file); if (f && t) t.textContent = f.name; const v = $('[data-look]'); if (f && v && f.type.startsWith('image/')) { v.src = URL.createObjectURL(f); v.hidden = false; } }));
  $$('[data-hue]', root).forEach(i => i.addEventListener('change', () => document.documentElement.style.setProperty('--p', i.dataset.hue)));
  $$('[data-live]', root).forEach(i => i.addEventListener('input', () => $$(i.dataset.live).forEach(t => t.textContent = i.value || i.placeholder)));
  $$('input[data-dark]', root).forEach(i => i.addEventListener('change', () => dark(i)));
  bulk();
}
const needs = (f, t) => $$('[data-needs]', f).forEach(n => { n.hidden = t < +n.dataset.needs; });

/* ---------- pilih orang ---------- */
function who(box) {
  const id = $('input[type=hidden]', box), lazy = box.dataset.lazy !== undefined, res = $('[data-res]', box), inp = $('[data-search] input', box), chosen = $('[data-chosen]', box), find = $('[data-search]', box);
  let n = 0;
  const load = async () => { const k = ++n; try { const t = await html(box.dataset.who + (box.dataset.who.includes('?') ? '&' : '?') + 'q=' + encodeURIComponent(inp.value)); if (k === n) { res.innerHTML = t; res.hidden = false; const c = $('[data-n]', box); if (c) c.textContent = $('[data-total]', res)?.dataset.total || ''; } } catch {} };
  inp.addEventListener('input', later(load, 200));
  inp.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); $('button', res)?.click(); } });
  res.addEventListener('click', e => { const b = e.target.closest('[data-id]'); if (!b) return; id.value = b.dataset.id; n++; if (lazy) { inp.value = b.dataset.new || ''; res.hidden = true; } const w = $('.who', b).cloneNode(true); const h = $('[data-face]', chosen); h.replaceChildren(...w.childNodes); chosen.hidden = false; find.hidden = true; $('.err', box)?.remove(); box.classList.remove('bad'); });
  $('[data-again]', chosen).addEventListener('click', () => { id.value = ''; inp.value = lazy ? '' : inp.value; chosen.hidden = true; find.hidden = false; lazy || res.children.length || load(); inp.focus(); });
  if (!lazy) return void (find.hidden || load());
  // Medan pilihan: senarai muncul bila ditekan dan hilang bila orang ke medan lain.
  inp.addEventListener('focus', load);
  const away = e => { if (!box.isConnected) return removeEventListener('pointerdown', away); if (!box.contains(e.target)) { n++; res.hidden = true; } };
  addEventListener('pointerdown', away); box.addEventListener('focusout', e => { if (e.relatedTarget && !box.contains(e.relatedTarget)) { n++; res.hidden = true; } });
}

/* ---------- tetapan kelulusan ---------- */
function rule(f) {
  const ol = $('.flow', f), add = $('[data-add]', f), on = $('[name=on]', f), T = $('template', f);
  const num = () => { const li = $$('[data-st]', ol); li.forEach((l, i) => { $('.d', l).textContent = i + 1; $('[data-del]', l).hidden = li.length < 2; }); add.closest('li').hidden = li.length > 3; f.classList.toggle('off', !on.checked); $$('[data-when]', f).forEach(x => x.hidden = !on.checked); const w = $('[data-always]', f); $('[data-min]', f).hidden = w.value === '1'; dirty(); };
  const dirty = () => { const s = $('[data-save]', f); s.hidden = !f.dataset.touched; };
  ol.addEventListener('click', e => { if (e.target.closest('[data-del]')) { e.target.closest('li').remove(); f.dataset.touched = 1; num(); } else if (e.target.closest('[data-add]')) { const l = T.content.firstElementChild.cloneNode(true), used = $$('select', ol).map(s => s.value), s = $('select', l); s.value = [...s.options].map(o => o.value).find(v => !used.includes(v)) || s.value; add.closest('li').before(l); f.dataset.touched = 1; num(); } });
  f.addEventListener('input', () => { f.dataset.touched = 1; num(); }); f.addEventListener('change', () => { f.dataset.touched = 1; if ($('[data-always]', f).value === '1') $('[name=min]', f).value = 0; num(); });
  num();
}

/* ---------- pilih banyak ---------- */
function bulk() {
  const bar = $('[data-bulk]'); if (!bar) return;
  const all = $$('[data-pick]'), on = all.filter(x => x.checked); bar.hidden = !on.length;
  if (on.length) { $('[data-count]', bar).textContent = on.length === 1 ? SAY.item : SAY.items.replace(':n', on.length); const a = $('[data-ids]', bar); if (a) a.href = a.dataset.ids + '?ids=' + on.map(x => x.value).join(','); }
}
document.addEventListener('change', e => { if (e.target.matches('[data-pick]')) bulk(); });
document.addEventListener('click', e => { if (e.target.closest('[data-none]')) { $$('[data-pick]').forEach(x => x.checked = false); bulk(); } });

/* ---------- pengimbas ---------- */
let au; const beep = ok => { try { au ??= new AudioContext(); au.resume(); const o = au.createOscillator(), g = au.createGain(), t = au.currentTime; o.frequency.value = ok ? 880 : 220; g.gain.setValueAtTime(.2, t); g.gain.exponentialRampToValueAtTime(.001, t + .15); o.connect(g).connect(au.destination); o.start(t); o.stop(t + .16); } catch {} navigator.vibrate?.(ok ? 40 : [100, 60, 100]); };
function scan(box) {
  const vid = $('video', box), say = $('[data-say]', box), form = $('form', box.closest('[data-scanbox]')), inp = $('[name=code]', form), hit = $('[data-hit]', box), btn = $('[data-cam]', box); let n = 0, last = ['', 0];
  const take = async c => {
    if (form.dataset.go) { const m = c.match(/\/q\/([a-z0-9]{12})\b/i); location.assign(form.dataset.go + encodeURIComponent(m ? m[1] : c.trim())); return; }
    const d = new FormData(form); d.set('code', c);
    try {
      const r = await fetch(form.action, { method: 'POST', body: d, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() } }), j = await r.json();
      beep(r.ok && j.new); say.textContent = j.message || ''; hit.replaceChildren();
      if (r.ok) { const w = document.createElement('div'), ns = 'http://www.w3.org/2000/svg', s = document.createElementNS(ns, 'svg'), u = document.createElementNS(ns, 'use'), b = document.createElement('strong'), m = document.createElement('small'); w.className = 'hit'; s.setAttribute('class', 'a'); s.setAttribute('viewBox', '0 0 120 96'); u.setAttribute('href', '#' + j.art); s.append(u); b.textContent = j.name; m.textContent = j.tag + ', ' + j.place; w.append(s, b, m); hit.append(w); refresh(); }
    } catch { toast(SAY.fail, true); }
    inp.value = '';
  };
  const refresh = later(async () => { try { const t = new DOMParser().parseFromString(await html(location.href, { headers: { 'X-Pop': '' } }), 'text/html'); $$('[data-sync]').forEach(x => { const y = $(`[data-sync="${x.dataset.sync}"]`, t); y && x.replaceWith(y); }); } catch {} }, 500);
  const reader = async () => {
    try { if ((await BarcodeDetector.getSupportedFormats()).includes('qr_code')) { const d = new BarcodeDetector({ formats: ['qr_code', 'code_128'] }); return async () => (await d.detect(vid))[0]?.rawValue; } } catch {}
    // iPhone tiada pembaca sendiri, jadi pembaca kita dimuat turun bila perlu.
    if (!window.ZXingWASM) await new Promise((ok, no) => { const s = document.createElement('script'); s.src = '/js/zxing/reader.js'; s.onload = ok; s.onerror = no; document.head.append(s); });
    ZXingWASM.prepareZXingModule({ overrides: { locateFile: () => '/js/zxing/zxing_reader.wasm' } });
    const c = document.createElement('canvas'), x = c.getContext('2d', { willReadFrequently: true });
    return async () => { const r = Math.min(1, 1024 / vid.videoWidth); c.width = vid.videoWidth * r; c.height = vid.videoHeight * r; x.drawImage(vid, 0, 0, c.width, c.height); return (await ZXingWASM.readBarcodes(x.getImageData(0, 0, c.width, c.height), { formats: ['QRCode', 'Code128'], maxNumberOfSymbols: 1 }))[0]?.text; };
  };
  const off = () => { n++; vid.srcObject?.getTracks().forEach(t => t.stop()); vid.srcObject = null; vid.hidden = true; btn.hidden = false; };
  const on = async () => {
    const g = ++n; btn.hidden = true; say.textContent = SAY.start;
    try {
      if (!navigator.mediaDevices) throw { name: 'https' };
      const s = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 } } });
      if (g !== n) return s.getTracks().forEach(t => t.stop());
      vid.srcObject = s; vid.hidden = false; await vid.play(); const look = await reader(); say.textContent = SAY.cam;
      while (g === n && box.isConnected) { const c = vid.videoWidth ? await look().catch(() => 0) : 0, t = Date.now(); if (c && g === n) { const fresh = c !== last[0] || t - last[1] > 1500; last = [c, t]; if (fresh) { await take(c); if (form.dataset.go) return off(); } } await new Promise(k => setTimeout(k, 120)); }
      off();
    } catch (e) { if (g !== n) return; off(); say.textContent = e.name === 'https' ? SAY.https : e.name === 'NotAllowedError' ? SAY.deny : SAY.nocam; }
  };
  btn.addEventListener('click', on);
  form.addEventListener('submit', e => { e.preventDefault(); e.stopPropagation(); inp.value.trim() && take(inp.value); });
  box.closest('dialog') && (stop = off); addEventListener('pagehide', off);
}

$$('form[data-now]').forEach(f => f.submit());
// Bank lambat mengesahkan: semak semula setiap 6 saat, paling lama dua minit.
$$('[data-wait]').forEach(w => { const k = 'wait-' + w.dataset.wait; let n = 0; try { n = +sessionStorage.getItem(k) || 0; sessionStorage.setItem(k, n + 1); } catch { n = 99; } if (n < 20) setTimeout(() => location.reload(), 6000); });
$$('[data-auto]').forEach(b => b.addEventListener('change', () => b.form.submit()));
ready(document); paint();
// Kertas sentiasa cerah walaupun skrin gelap.
let dim; addEventListener('beforeprint', () => { dim = document.documentElement.classList.contains('dk'); document.documentElement.classList.remove('dk'); }); addEventListener('afterprint', () => dim && document.documentElement.classList.add('dk'));
if (location.hash === '#print') print();
