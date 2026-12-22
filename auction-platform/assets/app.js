// Shared helpers for all pages.
const $ = (s, el = document) => el.querySelector(s);
const $$ = (s, el = document) => [...el.querySelectorAll(s)];

function esc(s) {
  return String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

/** Indian money format: ₹ 4.25 Cr / ₹ 50 L / ₹ 25,000 */
function money(n) {
  n = Number(n) || 0;
  const trim = x => x.toFixed(2).replace(/\.?0+$/, '');
  if (n >= 1e7) return '₹\u00a0' + trim(n / 1e7) + ' Cr';
  if (n >= 1e5) return '₹\u00a0' + trim(n / 1e5) + ' L';
  return '₹\u00a0' + n.toLocaleString('en-IN');
}

function initials(name) {
  return String(name || '?').trim().split(/\s+/).slice(0, 2).map(w => w[0]).join('').toUpperCase();
}

function avatar(photo, name, cls = 'avatar') {
  return photo ? `<img class="${cls}" src="${esc(photo)}" alt="">` : `<span class="${cls}">${esc(initials(name))}</span>`;
}

function toast(msg, isErr = false) {
  let t = document.querySelector('.toast');
  if (!t) { t = document.createElement('div'); t.className = 'toast'; document.body.appendChild(t); }
  t.textContent = msg;
  t.classList.toggle('err', isErr);
  t.style.display = 'block';
  t.classList.remove('show'); void t.offsetWidth; t.classList.add('show');
  clearTimeout(t._h);
  t._h = setTimeout(() => (t.style.display = 'none'), 3200);
}

/* ---------- little animations (same as the standalone app) ---------- */
const calm = () => matchMedia('(prefers-reduced-motion: reduce)').matches;

/** Confetti flying out from the centre of an element (used on SOLD). */
function burst(host, n = 28, spread = 220) {
  if (!host || calm()) return;
  const r = host.getBoundingClientRect(), layer = document.createElement('div');
  layer.className = 'burst';
  layer.style.left = r.left + r.width / 2 + 'px';
  layer.style.top = r.top + r.height / 2 + 'px';
  for (let i = 0; i < n; i++) {
    const s = document.createElement('i'), a = Math.random() * Math.PI * 2, d = spread * (.35 + Math.random() * .65);
    s.style.cssText = `--tx:${(Math.cos(a) * d).toFixed(0)}px;--ty:${(Math.sin(a) * d - spread * .15).toFixed(0)}px;--t:${(.7 + Math.random() * .6).toFixed(2)}s;--c:${['#F37021', '#FFE9A8', '#FFFFFF', '#349A56'][i % 4]}`;
    layer.appendChild(s);
  }
  document.body.appendChild(layer);
  setTimeout(() => layer.remove(), 1500);
}

const BALL = (document.querySelector('link[rel=icon]')?.href || '').replace('logo.svg', 'ball.svg');
/* ---- dark theme switch ---- */
const isNight = () => document.documentElement.classList.contains('night');
function setNight(on) { document.documentElement.classList.toggle('night', on); $$('[data-theme]').forEach(b => b.setAttribute('aria-checked', on)); }
document.addEventListener('click', e => { if (!e.target.closest('[data-theme]')) return; const on = !isNight(); setNight(on); try { localStorage.msa_theme = on ? 'dark' : 'light'; } catch { /* private window: lasts until the page closes */ } });
window.addEventListener('storage', e => { if (e.key === 'msa_theme') setNight(e.newValue === 'dark'); }); // other open windows follow
/** A ball flies off an element, with an optional label such as "+₹ 10,000" (a new bid). */
function hit(host, label = '', size = 1) {
  if (!host || calm()) return; const r = host.getBoundingClientRect(), b = document.createElement('img'); b.src = BALL; b.alt = ''; b.className = 'fly';
  b.style.cssText = `--s:${46 * size}px;--tx:${(innerWidth - r.left) * .7}px;--ty:${-r.top - 60}px;left:${r.left + 20}px;top:${r.top}px`;
  document.body.appendChild(b); setTimeout(() => b.remove(), 900);
  if (label) { const l = document.createElement('div'); l.className = 'plus'; l.textContent = label; l.style.cssText = `--s:${2.2 * size}rem;left:${r.left + r.width * .5}px;top:${r.top - 30 * size}px`; document.body.appendChild(l); setTimeout(() => l.remove(), 1250); }
}
/** Camera flashes from the crowd (projector, on SOLD). */
function flashes() {
  if (calm()) return; const d = document.createElement('div'); d.className = 'flash';
  d.innerHTML = Array.from({ length: 26 }, () => `<i style="left:${(Math.random() * 98).toFixed(1)}%;top:${(34 + Math.random() * 12).toFixed(1)}%;--w:${(Math.random() * 1.6).toFixed(2)}s"></i>`).join('');
  document.body.appendChild(d); setTimeout(() => d.remove(), 2600);
}
/** Broken stumps; with go they are hit first. */
const wicket = (go, w = 150) => `<svg class="wkt ${go && !calm() ? 'go' : ''}" viewBox="-50 -40 170 130" width="${w}" aria-hidden="true"><path d="M-50 88H120" stroke="#2C8A4B" stroke-width="5"/>${[0, 18, 36].map((x, i) => `<rect class="g s${i + 1}" x="${x + 6}" y="16" width="7" height="70" rx="3" fill="#E3BD83"/>`).join('')}<rect class="g b1" x="6" y="9" width="19" height="6" rx="3" fill="#C81F35"/><rect class="g b2" x="29" y="9" width="19" height="6" rx="3" fill="#C81F35"/><g class="ball"><circle cx="20" cy="74" r="9" fill="#D7263D"/><path d="M17 66Q23 74 17 82" fill="none" stroke="#FFF" stroke-width="1.6" stroke-dasharray="2 1.6"/></g></svg>`;
/** The umpire's signal for a six. */
const UMPIRE = '<svg class="ump" viewBox="0 0 160 170" width="132" aria-hidden="true"><path d="M50 92L30 20M110 92L130 20" stroke="#94857A" stroke-width="24" stroke-linecap="round"/><path d="M50 92L30 20M110 92L130 20" stroke="#F4F7F5" stroke-width="20" stroke-linecap="round"/><circle cx="29" cy="14" r="10" fill="#B9774C"/><circle cx="131" cy="14" r="10" fill="#B9774C"/><path d="M44 170V104Q44 84 64 84H96Q116 84 116 104V170Z" fill="#F4F7F5" stroke="#94857A" stroke-width="2"/><path d="M68 84L80 108L92 84Z" fill="#1F1713"/><path d="M80 108V170" stroke="#94857A" stroke-width="2"/><circle cx="80" cy="60" r="22" fill="#B9774C"/><path d="M70 66Q80 76 90 66" fill="none" stroke="#5A2F17" stroke-width="3" stroke-linecap="round"/><circle cx="72" cy="58" r="2.500" fill="#2B1A14"/><circle cx="88" cy="58" r="2.500" fill="#2B1A14"/><path d="M58 46H102L96 28Q80 20 64 28Z" fill="#FFF" stroke="#94857A" stroke-width="2"/><path d="M48 48H112" stroke="#1F1713" stroke-width="7" stroke-linecap="round"/></svg>';
function sixer(line) {
  if (calm()) return; const d = document.createElement('div'); d.className = 'six'; d.setAttribute('aria-hidden', 'true');
  d.innerHTML = `<img src="${BALL}" alt=""><b>SIX!</b><span>${esc(line)}</span>`; document.body.appendChild(d);
  setTimeout(() => { if (d.isConnected) burst(d.querySelector('b'), 60, Math.max(innerWidth, 500) * .6); }, 700); d.onclick = () => d.remove(); setTimeout(() => d.remove(), 3000);
}
/** The ball rolls down the pitch as the form is filled in: 4 runs for a needed answer, 1 for an extra one. */
function formOver(form) {
  const need = [...form.querySelectorAll('.field [required]')], all = [...form.querySelectorAll('.field input,.field select')], over = form.querySelector('.over'), good = el => (el.type === 'checkbox' ? el.checked : !!el.value.trim()) && el.checkValidity();
  const pop = (el, text, four) => { if (calm()) return; const s = document.createElement('span'); s.className = 'run' + (four ? ' four' : ''); s.setAttribute('aria-hidden', 'true'); s.textContent = text; s.style.top = el.offsetTop - 16 + 'px'; el.closest('.field').appendChild(s); setTimeout(() => s.remove(), 1250); };
  const scored = new Set(), draw = () => {
    const n = need.filter(good).length, runs = all.filter(good).reduce((a, el) => a + (el.required ? 4 : 1), 0);
    all.forEach(el => el.closest('.field').classList.toggle('done', good(el)));
    over.style.setProperty('--g', n / need.length); over.classList.toggle('full', n === need.length);
    over.querySelector('span').textContent = n === need.length ? 'All set. Play your shot!' : `${n} of ${need.length} needed answers done`; over.querySelector('b').textContent = runs + (runs === 1 ? ' run' : ' runs');
  };
  form.addEventListener('change', e => { draw(); const el = e.target; if (good(el) && !scored.has(el)) { scored.add(el); pop(el, el.required ? 'FOUR!' : '+1 run', el.required); } });
  form.addEventListener('invalid', e => { const f = e.target.closest('.field'); if (!f || calm()) return; f.classList.remove('shake'); void f.offsetWidth; f.classList.add('shake'); }, true);
  draw();
}
const OVER = `<div class="over"><div class="over-t"><span></span><b></b></div><div class="pitch" aria-hidden="true"><img src="${BALL}" alt=""><svg viewBox="0 0 40 50"><g fill="#F4F7F5"><rect x="22" y="14" width="3.500" height="32"/><rect x="28" y="14" width="3.500" height="32"/><rect x="34" y="14" width="3.500" height="32"/></g><g class="bat"><rect x="13" y="-6" width="4" height="16" rx="2" fill="#1F1713"/><rect x="10" y="9" width="10" height="36" rx="3" fill="#E3BD83" stroke="#8A5A22"/></g></svg></div></div>`;

document.addEventListener('DOMContentLoaded', () => {
  setTimeout(() => document.body.classList.remove('enter'), 900);
});

async function postJSON(path, data) {
  const body = new FormData();
  Object.entries(data).forEach(([k, v]) => body.append(k, v));
  body.append('csrf', window.APP.csrf);
  const res = await fetch(window.APP.base + '/' + path, { method: 'POST', body, credentials: 'same-origin' });
  let json;
  try { json = await res.json(); } catch { json = { ok: false, error: 'Server error (' + res.status + ')' }; }
  return json;
}

/** Poll a state URL; calls onState(state) only when the version changes. */
function pollState(url, onState, interval = 1000) {
  let v = 0, busy = false;
  async function tick() {
    if (busy) return;
    busy = true;
    try {
      const r = await fetch(url + (url.includes('?') ? '&' : '?') + 'v=' + v, { cache: 'no-store', credentials: 'same-origin' });
      if (r.ok) {
        const s = await r.json();
        if (!s.same) { v = s.v; onState(s); }
      }
    } catch (e) { /* network blip: try again next tick */ }
    busy = false;
  }
  tick();
  const h = setInterval(tick, interval);
  return { refresh: () => { v = 0; tick(); }, stop: () => clearInterval(h) };
}

/** Simple sound effects via Web Audio (no files needed). */
const Sfx = {
  ctx: null,
  on() { if (!this.ctx) this.ctx = new (window.AudioContext || window.webkitAudioContext)(); return this.ctx; },
  tone(freq, dur, type = 'sine', when = 0, vol = 0.2) {
    if (!this.ctx) return;
    const o = this.ctx.createOscillator(), g = this.ctx.createGain();
    o.type = type; o.frequency.value = freq;
    g.gain.setValueAtTime(vol, this.ctx.currentTime + when);
    g.gain.exponentialRampToValueAtTime(0.001, this.ctx.currentTime + when + dur);
    o.connect(g); g.connect(this.ctx.destination);
    o.start(this.ctx.currentTime + when); o.stop(this.ctx.currentTime + when + dur);
  },
  bid() { this.tone(880, 0.12, 'triangle'); },
  sold() { this.tone(120, 0.25, 'square', 0, 0.3); [523, 659, 784, 1047].forEach((f, i) => this.tone(f, 0.35, 'triangle', 0.25 + i * 0.12)); },
  unsold() { this.tone(300, 0.3, 'sawtooth', 0, 0.15); this.tone(200, 0.4, 'sawtooth', 0.3, 0.15); },
  next() { this.tone(660, 0.1); this.tone(990, 0.15, 'sine', 0.1); },
};

// Copy buttons: <button data-copy="#inputId">
document.addEventListener('click', e => {
  const b = e.target.closest('[data-copy]');
  if (!b) return;
  const el = document.querySelector(b.dataset.copy);
  navigator.clipboard.writeText(el.value || el.textContent).then(() => toast('Copied!'));
});

// Confirm prompts: <form data-confirm="Are you sure?">
document.addEventListener('submit', e => {
  const m = e.target.dataset.confirm;
  if (m && !confirm(m)) e.preventDefault();
});

// <input type="file" data-shrink> (or data-shrink="longest side"): phone photos are often over the upload limit, so make them smaller first.
document.addEventListener('change', async e => {
  const inp = e.target, file = inp.files?.[0];
  if (!inp.matches?.('[data-shrink]') || !file || file.size < 700000) return;
  const btn = inp.form?.querySelector('button:not([type=button])');
  if (btn) btn.disabled = true;
  try {
    const img = await createImageBitmap(file, { imageOrientation: 'from-image' }), k = Math.min(1, (+inp.dataset.shrink || 1200) / Math.max(img.width, img.height));
    const c = document.createElement('canvas');
    c.width = Math.round(img.width * k); c.height = Math.round(img.height * k);
    const g = c.getContext('2d');
    g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height); g.drawImage(img, 0, 0, c.width, c.height);
    const blob = await new Promise(r => c.toBlob(r, 'image/jpeg', .86));
    if (blob && inp.files[0] === file) { const d = new DataTransfer(); d.items.add(new File([blob], 'photo.jpg', { type: 'image/jpeg' })); inp.files = d.files; }
  } catch { /* the browser could not read it: send the original and let the server decide */ }
  if (btn) btn.disabled = false;
});

/* The watermark is faint over a long page and clear at its end. */
document.addEventListener('DOMContentLoaded', () => { const f = $('.foot'), w = $('.wm'); if (f && w) new IntersectionObserver(es => w.classList.toggle('clear', es[es.length - 1].isIntersecting)).observe(f); });
