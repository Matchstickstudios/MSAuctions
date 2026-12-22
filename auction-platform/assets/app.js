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
  if (n >= 1e7) return '₹ ' + trim(n / 1e7) + ' Cr';
  if (n >= 1e5) return '₹ ' + trim(n / 1e5) + ' L';
  return '₹ ' + n.toLocaleString('en-IN');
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

/** Pixel confetti flying out from the centre of an element (used on SOLD). */
function burst(host, n = 28, spread = 220) {
  if (!host || calm()) return;
  const r = host.getBoundingClientRect(), layer = document.createElement('div');
  layer.className = 'burst';
  layer.style.left = r.left + r.width / 2 + 'px';
  layer.style.top = r.top + r.height / 2 + 'px';
  for (let i = 0; i < n; i++) {
    const s = document.createElement('i'), a = Math.random() * Math.PI * 2, d = spread * (.35 + Math.random() * .65);
    s.style.cssText = `--tx:${(Math.cos(a) * d).toFixed(0)}px;--ty:${(Math.sin(a) * d - spread * .15).toFixed(0)}px;--t:${(.7 + Math.random() * .6).toFixed(2)}s;--c:${['#C6FF3D', '#6D3BFF', '#FFFFFF', '#FF3D7F'][i % 4]}`;
    layer.appendChild(s);
  }
  document.body.appendChild(layer);
  setTimeout(() => layer.remove(), 1500);
}

/** Small pixels drifting up behind the page. */
function pixels() {
  const box = document.createElement('div');
  box.className = 'pixels';
  box.setAttribute('aria-hidden', 'true');
  for (let i = 0; i < 14; i++) {
    const e = document.createElement('i'), s = 3 + Math.random() * 5;
    e.style.cssText = `--x:${(Math.random() * 100).toFixed(1)}%;--s:${s.toFixed(1)}px;--d:${(9 + Math.random() * 10).toFixed(1)}s;--w:${(-Math.random() * 18).toFixed(1)}s;--c:${i % 3 ? '#6D3BFF' : '#C6FF3D'}`;
    box.appendChild(e);
  }
  document.body.prepend(box);
}
document.addEventListener('DOMContentLoaded', () => {
  if (!document.body.classList.contains('ovl')) pixels(); // never on the stream overlay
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
