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

/** Black or white, whichever is easier to read on this colour. */
const inkOn = c => { const [r, g, b] = [1, 3, 5].map(i => { const v = parseInt(String(c).slice(i, i + 2), 16) / 255; return v <= .04045 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4; }), l = .2126 * r + .7152 * g + .0722 * b; return 1.05 / (l + .05) > (l + .05) / .059 ? '#FFF' : '#1F1713'; };
/** A team's logo in front of its name. Nothing when the team has no logo. */
/** The writing on the highest bidder's button: white on every colour except light ones such as yellow. */
const inkBtn = c => { const [r, g, b] = [1, 3, 5].map(i => { const v = parseInt(String(c).slice(i, i + 2), 16) / 255; return v <= .04045 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4; }); return .2126 * r + .7152 * g + .0722 * b < .5 ? '#FFF' : '#1F1713'; };
const teamLogo = src => src ? `<img class="tl" src="${esc(src)}" alt="">` : '';
function avatar(photo, name, cls = 'avatar') {
  return photo ? `<img class="${cls}" src="${esc(photo)}" alt="">` : `<span class="${cls}">${esc(initials(name))}</span>`;
}

function toast(msg, err = false) {
  let t = $('.toast'); if (!t) { t = document.createElement('div'); t.className = 'toast'; t.setAttribute('role', 'status'); t.setAttribute('popover', 'manual'); document.body.appendChild(t); }
  t.textContent = msg; t.classList.toggle('err', err); t.style.display = 'block'; t.classList.remove('show'); void t.offsetWidth; t.classList.add('show');
  try { t.hidePopover(); t.showPopover(); } catch { /* older browser: it still shows on the page */ } // brings it above an open popup
  clearTimeout(t._h); t._h = setTimeout(() => (t.style.display = 'none'), 3200);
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
  topBox().appendChild(layer);
  setTimeout(() => layer.remove(), 1500);
}

const BALL = (document.querySelector('link[rel=icon]')?.href || '').replace('logo.svg', 'ball.svg');
/* ---------------- popups in the site's own look ---------------- */
// Little animations go inside the open popup, because a popup covers everything else on the page.
const topBox = () => $$('dialog[open]').pop() || document.body;
/** Ask before doing something. Gives true or false. With "word", that text must be typed first. */
function sure(text, ok = 'Yes', { title = 'Are you sure?', no: cancel = 'Cancel', bad = false, word = '' } = {}) {
  return new Promise(done => {
    const d = document.createElement('dialog'); d.className = 'pop ask'; d.setAttribute('aria-labelledby', 'askT'); d.setAttribute('aria-describedby', 'askP');
    d.innerHTML = `<form method="dialog" novalidate><h2 id="askT">${esc(title)}</h2><p id="askP">${esc(text)}</p>${word ? `<div class="field"><label for="askW">Type <b>${esc(word)}</b> to continue</label><input type="text" id="askW" autocomplete="off" autocapitalize="none"></div>` : ''}
      <div class="pop-b"><button type="button" class="btn btn-ghost" data-no>${esc(cancel)}</button><button class="btn ${bad ? 'btn-bad' : ''}" value="yes">${esc(ok)}</button></div></form>`;
    document.body.appendChild(d);
    const yes = d.querySelector('[value=yes]'), no = d.querySelector('[data-no]'), w = d.querySelector('#askW');
    if (w) { yes.disabled = true; w.oninput = () => { yes.disabled = w.value.trim() !== word.trim(); }; }
    const end = v => { if (!d.isConnected) return; d.close(); d.remove(); done(v); };
    no.onclick = () => end(false); d.onclick = e => { if (e.target === d) end(false); }; // a click beside the popup is a No
    d.onclose = d.oncancel = () => end(false); d.querySelector('form').onsubmit = e => { e.preventDefault(); if (!yes.disabled) end(true); };
    d.showModal(); (w || (bad ? no : yes)).focus();
  });
}
window.addEventListener('hashchange', () => $$('dialog.ask').forEach(d => d.close()));

/* ---------------- form fields: numbers only, and errors under the field ----------------
   data-amt is an amount such as 500000, 5L or 1Cr. data-num="10" takes only digits, at most 10. data-kind="mobile" or "utr" needs the full length. data-min / data-max limit the number, data-dec allows a decimal point. */
/** A mobile number without +91 or 0 in front. */
const tenDigits = v => String(v ?? '').replace(/\D/g, '').replace(/^(?:0091|91|0)(?=\d{10}$)/, '');
const strict = el => !!el.dataset && (!!el.dataset.num || el.dataset.amt != null);
function numWhy(el) {
  const v = el.value.trim(), n = v.length, d = el.dataset; if (!v) return '';
  if (d.amt != null) return /^₹?\s*(\d[\d,]*\.?\d*|\.\d+)\s*(k|l|lakhs?|lac|cr|crore)?$/i.test(v) ? '' : 'Type an amount, like 500000, 5L or 1Cr.';
  if (d.kind === 'mobile') return n < 10 ? `A mobile number has 10 digits. You entered ${n}.` : /^[6-9]/.test(v) ? '' : 'An Indian mobile number starts with 6, 7, 8 or 9.';
  if (d.kind === 'utr') return n < 12 ? `The Payment ID has 12 digits. You entered ${n}.` : '';
  if (d.min && +v < +d.min || d.max && +v > +d.max) return d.min && d.max ? `Enter a number from ${d.min} to ${d.max}.` : d.min ? `Enter ${d.min} or more.` : `Enter ${d.max} or less.`;
  return '';
}
function fieldWhy(el) {
  if (strict(el)) { const m = numWhy(el); if (m) return m; }
  const v = el.validity; if (v.valid) return '';
  if (v.valueMissing) return el.type === 'file' ? 'Please choose a picture.' : el.tagName === 'SELECT' ? 'Please choose one.' : 'Please fill this in.';
  if (v.typeMismatch) return el.type === 'email' ? 'Enter a full email address, like name@example.com.' : 'Enter a full web address, starting with https://';
  return v.patternMismatch && el.title ? el.title : v.tooShort ? `Enter at least ${el.minLength} characters.` : el.validationMessage;
}
let errNo = 0;
function showWhy(el, text) {
  const f = el.closest('.field') || el.parentElement; let m = f.querySelector('.ferr');
  if (!text) { if (m) m.remove(); el.removeAttribute('aria-invalid'); if (m && el.getAttribute('aria-describedby') === m.id) el.removeAttribute('aria-describedby'); return; }
  if (!m) { m = document.createElement('div'); m.className = 'ferr'; m.id = 'ferr' + ++errNo; m.setAttribute('role', 'alert'); f.appendChild(m); }
  if (m.textContent !== text) m.textContent = text; el.setAttribute('aria-invalid', 'true'); el.setAttribute('aria-describedby', m.id);
}
document.addEventListener('input', e => {
  const el = e.target, max = +el.dataset?.num, amt = el.dataset?.amt != null; if (!max && !amt) { if (el.getAttribute?.('aria-invalid')) showWhy(el, fieldWhy(el)); return; }
  const was = el.value; let v = amt ? was.replace(/[^\d.,\sachkloresCHKLORESA₹]/g, '') : el.dataset.dec != null ? was.replace(/[^\d.]/g, '').replace(/(\..*)\./g, '$1').replace(/(\.\d\d).+/, '$1') : was.replace(/\D/g, ''), note = v === was || !amt && v === was.replace(/\s/g, '') ? '' : amt ? 'Type an amount, like 500000, 5L or 1Cr.' : 'Only numbers can go here.';
  if (el.dataset.kind === 'mobile' && v.length > 10) { const t = tenDigits(v); if (t.length === 10) { v = t; note = ''; } } // pasted or filled in with +91
  if (max && v.length > max) { v = v.slice(0, max); note = el.dataset.kind === 'mobile' ? 'Only 10 digits, without +91 or 0.' : `At most ${max} digits.`; }
  if (v !== was) { const at = Math.max(0, el.selectionStart - (was.length - v.length)); el.value = v; try { el.setSelectionRange(at, at); } catch { /* not a text field */ } }
  const why = numWhy(el); el.setCustomValidity(why);
  if (note) showWhy(el, note); else if (!why) showWhy(el, ''); else if (el.getAttribute('aria-invalid')) showWhy(el, why); // while typing, an unfinished number is not an error yet
}, true);
document.addEventListener('focusout', e => { const el = e.target; if (el.matches?.('input,select,textarea') && el.value && !el.closest('dialog.ask')) showWhy(el, fieldWhy(el)); });
document.addEventListener('change', e => { const el = e.target; if (el.getAttribute?.('aria-invalid')) showWhy(el, fieldWhy(el)); });
// The browser's own error bubbles are replaced by a line under the field. The first wrong field gets the cursor.
let firstBad = null;
function point(el) { showWhy(el, fieldWhy(el)); if (firstBad) return; firstBad = el; setTimeout(() => { firstBad = null; }); el.closest('details:not([open])')?.setAttribute('open', ''); el.focus({ preventScroll: true }); el.scrollIntoView({ block: 'center', behavior: calm() ? 'auto' : 'smooth' }); }
document.addEventListener('invalid', e => { e.preventDefault(); point(e.target); }, true);
document.addEventListener('submit', e => { const bad = [...e.target.elements].filter(el => strict(el) && numWhy(el)); if (!bad.length) return; e.preventDefault(); e.stopImmediatePropagation(); bad.forEach(point); }, true);

/* ---------------- the "Next bid" bar in the bidding popup ---------------- */
/** Shows the amount that the next click on a team will bid. It can be typed, or raised with the buttons.
    stepAt(amount) gives the bid step, purse sizes the quick buttons, paint() redraws the team buttons. */
function bidBar(stepAt, purse, paint) {
  const c = $('#customAmt'), box = $('#nextBar'), say = n => parseAmount(money(n)) === n ? money(n) : '₹ ' + n.toLocaleString('en-IN');
  const raw = Math.max(1, purse / 100), ten = 10 ** Math.floor(Math.log10(raw)), unit = Math.max(1, (raw >= 5 * ten ? 5 : raw >= 2 * ten ? 2 : 1) * ten);
  let want = null, asked = false, st = { next: 0, bid: 0, led: false, top: 0 }; // want: an amount the organiser chose; null means the normal next bid
  const typing = () => document.activeElement === c, amount = () => want ?? st.next;
  const low = () => want === null || want >= st.bid + (st.led ? 1 : 0) ? '' : st.led ? `The bid is already ${say(st.bid)}. Type more than that.` : `The base price is ${say(st.bid)}. Type that or more.`;
  const why = () => (typing() || c.getAttribute('aria-invalid') ? numWhy(c) : '') || low();
  function buttons() {
    const now = Math.max(amount(), st.next), step = stepAt(now), adds = [1, 2, 5, 10].map(n => n * unit).filter(n => n > step).slice(0, 3);
    box.classList.toggle('set', want !== null);
    $('[data-less]', box).disabled = amount() <= st.next; $('[data-more]', box).disabled = now + step > st.top;
    $$('[data-add]', box).forEach((b, i) => { b.hidden = !adds[i]; b.dataset.add = adds[i] || 0; b.textContent = '+' + say(adds[i] || 0); b.disabled = now + adds[i] > st.top; });
  }
  /** After Enter, the left side shows the typed amount as the asking price, until a team takes it or it is cleared. */
  function left() {
    const el = $('#stage .stage-bid'), on = asked && !low() && st.next > 0 && amount() !== st.bid; let n = $('#askNote');
    if (!on) { asked = false; if (n && el) { n.remove(); el.textContent = say(st.bid); el.classList.remove('asking'); } return; }
    if (!el) return;
    if (!n) { n = document.createElement('div'); n.id = 'askNote'; n.className = 'ask-note'; el.after(n); }
    el.textContent = say(amount()); el.classList.add('asking'); n.textContent = 'Asking price. Click the team that bids it.';
  }
  function set(n) { want = n === null || n === st.next ? null : n; c.value = say(amount()); c.setCustomValidity(''); showWhy(c, ''); buttons(); left(); }
  c.addEventListener('input', () => { const v = c.value.trim(); want = v ? parseAmount(v) : null; if (want === st.next) want = null; c.setCustomValidity(numWhy(c) || low()); asked = false; left(); buttons(); paint(); });
  c.addEventListener('focus', () => c.select());
  c.addEventListener('blur', () => { if (!why() && c.validity.valid) c.value = say(amount()); }); // the team buttons are not redrawn here, so a click on one is never lost
  c.addEventListener('keydown', e => {
    if (e.key !== 'Enter' && e.key !== 'Escape') return;
    e.preventDefault(); e.stopPropagation();
    if (e.key === 'Escape') set(null); else if (why()) return showWhy(c, why());
    asked = e.key === 'Enter'; left(); $('#bidBox').focus({ preventScroll: true }); paint(); // now the number keys choose the team
  });
  box.addEventListener('click', e => {
    const b = e.target.closest('button'); if (!b || b.disabled) return;
    const now = Math.max(amount(), st.next);
    set(b.dataset.less != null ? Math.max(st.next, now - stepAt(now - 1)) : now + (b.dataset.more != null ? stepAt(now) : +b.dataset.add)); paint();
  });
  return { amount, why, set,
    /** New state: a new bid or player brings back the normal next bid, unless an amount is being typed. */
    update(next, bid, led, top, fresh) { const moved = fresh || st.next !== next || st.bid !== bid || st.led !== led; st = { next, bid, led, top }; if (moved && (fresh || !typing())) { asked = false; set(null); } else { buttons(); left(); } } };
}

/* ---------------- settings: the Save bar ---------------- */
// As soon as something is edited, the Save button stays in view at the bottom of the screen until it is saved or undone.
let editing = null;
const unsaved = () => editing?.on() ? editing : null;
const leaveOk = (verb = 'Leave') => sure('What you changed is not saved yet.', verb + ' without saving', { title: verb + ' without saving?', no: verb === 'Leave' ? 'Stay here' : 'Keep editing', bad: true });
const formState = f => JSON.stringify([...new FormData(f)].map(([k, v]) => [k, v instanceof File ? v.name : v]));
/** failed: the server sent the form back with an error, so what it shows is not saved yet. */
function saveBar(form, failed = false) {
  const bar = $('.savebar', form), snap = () => formState(form), was = snap();
  const me = editing = { at: location.hash, done: false, on: () => !me.done && form.isConnected && (failed || snap() !== was) };
  const look = () => { const on = me.on(); if (bar.classList.contains('on') === on) return; bar.classList.toggle('on', on); $('[role=status]', bar).textContent = on ? 'Changes not saved' : ''; };
  form.addEventListener('input', look); form.addEventListener('change', look); look();
  $('[data-undo-edit]', bar).onclick = () => {
    if (failed) { me.done = true; return location.assign(location.href); }
    form.reset(); [...form.elements].forEach(el => { el.setCustomValidity(''); if (el.getAttribute('aria-invalid')) showWhy(el, ''); }); look(); toast('Your changes were undone.');
  };
}
addEventListener('beforeunload', e => { if (unsaved()) e.preventDefault(); }); // closing the tab: the browser asks in its own words

/* ---------------- add and edit in a popup ---------------- */
/** Open a popup with a form in it. ✕, Cancel, Escape and a click beside it close it, and ask first when something was changed. */
function formPop(d, closed = () => {}) {
  const f = $('form', d), was = formState(f); let down = null;
  const me = editing = { at: location.hash, done: false, on: () => !me.done && d.open && f.isConnected && formState(f) !== was };
  const ask = async () => { if (me.on() && !await leaveOk('Close')) return; me.done = true; if (d.open) d.close(); };
  d.addEventListener('cancel', e => { if (e.target === d) { e.preventDefault(); ask(); } }); // choosing no file also sends "cancel", from the file field
  d.addEventListener('close', () => closed());
  d.addEventListener('pointerdown', e => { down = e.target; }); d.addEventListener('click', e => { if (e.target === d && down === d) ask(); });
  $$('[data-close]', d).forEach(b => b.onclick = ask);
  d.showModal(); (matchMedia('(hover:hover) and (pointer:fine)').matches ? $('input:not([type=hidden])', f) : d).focus(); // on a phone the keyboard stays away until a field is tapped
}
/* Icon players in the team form: add a row (at most 5) or take one away. */
document.addEventListener('click', e => {
  const add = e.target.closest?.('[data-icadd]'), del = e.target.closest?.('[data-icdel]'); if (!add && !del) return;
  const box = (add || del).closest('.icons'), list = $('.ic-list', box);
  if (add) { list.append($('template', box).content.cloneNode(true)); list.lastElementChild.querySelector('[name^=ic_name]').focus(); } else { del.closest('.ic-row').remove(); $('[data-icadd]', box).focus(); }
  $('[data-icadd]', box).hidden = list.children.length >= 5;
});
/** Show the chosen picture beside its file field. */
document.addEventListener('change', e => {
  const pic = e.target.closest?.('.pic'), file = e.target.files?.[0]; if (!pic || !file || !/^image\//.test(file.type)) return;
  const old = $('.avatar', pic), img = new Image(); img.className = old.className; img.alt = ''; img.src = URL.createObjectURL(file); old.replaceWith(img);
});

/* ---------------- the "Powered by Matchstick Studios" loader ---------------- */
const ASSETS = new URL('.', document.currentScript.src).href;
const LOADER = `<svg viewBox="0 0 172 312" aria-hidden="true"><image class="fl" href="${ASSETS}logo-flame.webp" x="0" y="0" width="124" height="254"/><image class="w" href="${ASSETS}logo-stick-w.webp" x="20" y="214" width="152" height="98"/></svg><small>Powered by</small><svg class="wdm" viewBox="194 71 620 196" role="img" aria-label="Matchstick Studios"><image href="${ASSETS}logo-word.webp" x="194" y="71" width="620" height="104"/><image class="w" href="${ASSETS}logo-studios-w.webp" x="292" y="185" width="408" height="81"/></svg><span class="burn"><u></u></span>`;
/** With ms it closes by itself, or with a click. Without ms it stays until the returned function is called, and shows for at least 0.9 s.
    Returns that function; .now() closes at once, .gone is a promise for the moment it closes. */
function loader(ms = 0, text = '') {
  $$('.ld').forEach(x => x._end ? x._end() : x.remove());
  const d = document.createElement('div'), from = performance.now(); let over; const gone = new Promise(r => { over = r; });
  d.className = 'ld' + (ms ? '' : ' wait'); d.setAttribute('role', 'status'); d.style.setProperty('--d', (ms || 1100) + 'ms');
  d.innerHTML = `<div>${LOADER}${text ? `<em>${esc(text)}</em>` : ''}</div>`; document.body.append(d);
  const now = d._end = () => { if (d.classList.contains('out')) return; d.classList.add('out'); setTimeout(() => d.remove(), 350); over(); };
  if (ms) { d.onclick = now; setTimeout(now, ms); }
  return Object.assign(() => { setTimeout(now, Math.max(0, 900 - (performance.now() - from))); return gone; }, { now, gone });
}

/* ---------------- like an app: menu, tabs that stay in view, install ---------------- */
document.addEventListener('click', e => {
  const m = $('#menu'); if (!m) return;
  if (e.target.closest('[data-menu]')) return m.showModal();
  if (m.open && (e.target === m || e.target.closest('#menu a,#menu .x'))) m.close();
});
let headEye = null;
/** The auction's tabs stay under the top bar while the page scrolls; its picture and name scroll away. */
function pinTabs() {
  const on = $('main .tabs .active'); if (on) on.parentNode.scrollLeft = on.offsetLeft - on.parentNode.offsetLeft - 40; // on a phone the filter row scrolls sideways
  headEye?.disconnect(); const h = $('.t-head'), n = h && $('.tabs', h), b = $('.topbar'); if (!n || !b) return;
  headEye = new ResizeObserver(() => { h.style.top = b.offsetHeight - h.offsetHeight + n.offsetHeight + 'px'; }); headEye.observe(h);
}
let installAsk = null;
const isIos = /iPhone|iPad|iPod/.test(navigator.userAgent) || navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1;
const canInstall = () => !!installAsk || isIos && location.protocol === 'https:' && !navigator.standalone;
const showInstall = () => $$('[data-install]').forEach(b => { b.hidden = !canInstall(); });
addEventListener('beforeinstallprompt', e => { e.preventDefault(); installAsk = e; showInstall(); });
addEventListener('appinstalled', () => { installAsk = null; showInstall(); toast('Installed. Open it from your home screen or apps.'); });
document.addEventListener('click', e => {
  if (!e.target.closest('[data-install]')) return; $('#menu')?.close();
  if (installAsk) { const a = installAsk; installAsk = null; a.prompt(); a.userChoice.finally(showInstall); }
  else sure('Tap the Share button in your browser, then choose “Add to Home Screen”.', 'OK', { title: 'Install on this device', no: 'Close' });
});

/* The eye in a password box: show what is typed, or hide it again. It is always hidden again when the form is sent. */
function eye(b, on) { const i = b.parentElement.querySelector('input'); i.type = on ? 'text' : 'password'; b.setAttribute('aria-pressed', on); b.title = on ? 'Hide password' : 'Show password'; }
document.addEventListener('mousedown', e => { if (e.target.closest('.pw-eye')) e.preventDefault(); }); // the typing place stays where it was
document.addEventListener('click', e => { const b = e.target.closest('.pw-eye'); if (b) eye(b, b.getAttribute('aria-pressed') !== 'true'); });
document.addEventListener('submit', e => e.target.querySelectorAll('.pw-eye').forEach(b => eye(b, false)), true);

/** The live auction page before there is anything to auction: what is missing, and where to add it. */
function setupFirst(teams, players, url) {
  const n = (x, w) => `${x} ${w}${x === 1 ? '' : 's'}`, few = teams < 2;
  return `<h2 style="margin:0">${few ? 'Add your teams first' : 'Add your players first'}</h2><p class="muted" style="margin:8px 0 0">You need at least 2 teams and 1 player to start. You have ${n(teams, 'team')} and ${n(players, 'player')}.</p>
    <div class="big-next">${few ? `<a class="btn btn-lg" href="${url.teams}">Add teams →</a>` : ''}${players ? '' : `<a class="btn btn-lg ${few ? 'btn-ghost' : ''}" href="${url.players}">Add players${few ? '' : ' →'}</a>`}${few || players ? '' : `<a class="btn btn-lg btn-ghost" href="${url.link}">Share the sign-up link</a>`}</div>`;
}
function parseAmount(v) {
  v = String(v ?? '').toLowerCase().replace(/[,₹\s]/g, ''); if (!v) return 0; let m;
  if ((m = v.match(/^([\d.]+)(cr|crore)$/))) return Math.round(+m[1] * 1e7);
  if ((m = v.match(/^([\d.]+)(l|lakh|lac|lakhs)$/))) return Math.round(+m[1] * 1e5);
  if ((m = v.match(/^([\d.]+)k$/))) return Math.round(+m[1] * 1e3);
  return Math.round(+v) || 0;
}

/* ---- dark theme switch ---- */
const isNight = () => document.documentElement.classList.contains('night');
function setNight(on) { document.documentElement.classList.toggle('night', on); $$('[data-theme]').forEach(b => b.setAttribute('aria-checked', on)); }
document.addEventListener('click', e => { if (!e.target.closest('[data-theme]')) return; const on = !isNight(); setNight(on); try { localStorage.msa_theme = on ? 'dark' : 'light'; } catch { /* private window: lasts until the page closes */ } });
window.addEventListener('storage', e => { if (e.key === 'msa_theme') setNight(e.newValue === 'dark'); }); // other open windows follow
/** A ball flies off an element, with an optional label such as "+₹ 10,000" (a new bid). */
function hit(host, label = '', size = 1) {
  if (!host || calm()) return; const r = host.getBoundingClientRect(), b = document.createElement('img'); b.src = BALL; b.alt = ''; b.className = 'fly';
  b.style.cssText = `--s:${46 * size}px;--tx:${(innerWidth - r.left) * .7}px;--ty:${-r.top - 60}px;left:${r.left + 20}px;top:${r.top}px`;
  topBox().appendChild(b); setTimeout(() => b.remove(), 900);
  if (label) { const l = document.createElement('div'); l.className = 'plus'; l.textContent = label; l.style.cssText = `--s:${2.2 * size}rem;left:${r.left + r.width * .5}px;top:${r.top - 30 * size}px`; topBox().appendChild(l); setTimeout(() => l.remove(), 1250); }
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
  const need = [...form.querySelectorAll('.field [required]')], all = [...form.querySelectorAll('.field input,.field select')], over = form.querySelector('.over'), good = el => (el.type === 'checkbox' ? el.checked : !!el.value.trim()) && el.validity.valid && !(strict(el) && numWhy(el));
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

/** A .zip made of files as they are (not made smaller): [[name, bytes], …]. */
function zipStore(files) {
  const T = zipStore.t ||= Array.from({ length: 256 }, (_, n) => { let c = n; for (let k = 0; k < 8; k++) c = c & 1 ? 0xEDB88320 ^ (c >>> 1) : c >>> 1; return c >>> 0; });
  const crc = b => { let c = ~0; for (let i = 0; i < b.length; i++) c = T[(c ^ b[i]) & 255] ^ (c >>> 8); return ~c >>> 0; };
  const enc = new TextEncoder(), parts = [], dir = []; let at = 0;
  for (const [name, data] of files) {
    const n = enc.encode(name), sum = crc(data), h = new DataView(new ArrayBuffer(30)), d = new DataView(new ArrayBuffer(46));
    h.setUint32(0, 0x04034b50, true); h.setUint16(4, 20, true); h.setUint16(6, 0x800, true); h.setUint16(12, 0x21, true); h.setUint32(14, sum, true); h.setUint32(18, data.length, true); h.setUint32(22, data.length, true); h.setUint16(26, n.length, true);
    d.setUint32(0, 0x02014b50, true); d.setUint16(4, 20, true); d.setUint16(6, 20, true); d.setUint16(8, 0x800, true); d.setUint16(14, 0x21, true); d.setUint32(16, sum, true); d.setUint32(20, data.length, true); d.setUint32(24, data.length, true); d.setUint16(28, n.length, true); d.setUint32(42, at, true);
    parts.push(h.buffer, n, data); dir.push(d.buffer, n); at += 30 + n.length + data.length;
  }
  const size = dir.reduce((a, x) => a + x.byteLength, 0), end = new DataView(new ArrayBuffer(22));
  end.setUint32(0, 0x06054b50, true); end.setUint16(8, files.length, true); end.setUint16(10, files.length, true); end.setUint32(12, size, true); end.setUint32(16, at, true);
  return new Blob([...parts, ...dir, end.buffer], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
}
/** An Excel file with one sheet, which Google Sheets opens too. A cell is text, a number, or a picture ({ jpg: bytes, w, h }); the same picture object in many cells is stored once. */
function xlsxFile(head, rows, wide = [30, 14, 14, 28]) {
  const enc = new TextEncoder(), XML = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n', O = 'http://schemas.openxmlformats.org/', REL = O + 'officeDocument/2006/relationships', PKG = O + 'package/2006/relationships';
  const x = s => String(s ?? '').replace(/[\x00-\x08\x0B\x0C\x0E-\x1F]/g, '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const cell = (v, r, c) => (typeof v === 'number' ? `<c r="${String.fromCharCode(65 + c)}${r}" s="${r > 1 ? 2 : 1}"><v>${v}</v></c>` : typeof v === 'string' && v !== '' ? `<c r="${String.fromCharCode(65 + c)}${r}" s="${r > 1 ? 2 : 1}" t="inlineStr"><is><t xml:space="preserve">${x(v)}</t></is></c>` : '');
  const rels = list => XML + `<Relationships xmlns="${PKG}">${list.map(([id, type, to]) => `<Relationship Id="${id}" Type="${REL}/${type}" Target="${to}"/>`).join('')}</Relationships>`;
  const pics = rows.flatMap((r, i) => r.map((v, c) => [v, i, c]).filter(([v]) => v?.jpg)), media = [...new Set(pics.map(p => p[0]))], PX = 9525;
  const files = [['[Content_Types].xml', XML + `<Types xmlns="${O}package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Default Extension="jpeg" ContentType="image/jpeg"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>${pics.length ? '<Override PartName="/xl/drawings/drawing1.xml" ContentType="application/vnd.openxmlformats-officedocument.drawing+xml"/>' : ''}</Types>`],
    ['_rels/.rels', rels([['rId1', 'officeDocument', 'xl/workbook.xml']])],
    ['xl/workbook.xml', XML + `<workbook xmlns="${O}spreadsheetml/2006/main" xmlns:r="${REL}"><sheets><sheet name="Players" sheetId="1" r:id="rId1"/></sheets></workbook>`],
    ['xl/_rels/workbook.xml.rels', rels([['rId1', 'worksheet', 'worksheets/sheet1.xml'], ['rId2', 'styles', 'styles.xml']])],
    ['xl/styles.xml', XML + `<styleSheet xmlns="${O}spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="center"/></xf></cellXfs></styleSheet>`],
    ['xl/worksheets/sheet1.xml', XML + `<worksheet xmlns="${O}spreadsheetml/2006/main" xmlns:r="${REL}"><sheetFormatPr defaultRowHeight="15"/><cols><col min="1" max="1" width="13" customWidth="1"/>${wide.map((w, i) => `<col min="${i + 2}" max="${i + 2}" width="${w}" customWidth="1"/>`).join('')}</cols><sheetData><row r="1">${head.map((v, c) => cell(v, 1, c)).join('')}</row>${rows.map((r, i) => `<row r="${i + 2}" ht="96" customHeight="1">${r.map((v, c) => cell(v, i + 2, c)).join('')}</row>`).join('')}</sheetData>${pics.length ? '<drawing r:id="rId1"/>' : ''}</worksheet>`]];
  if (pics.length) {
    files.push(['xl/worksheets/_rels/sheet1.xml.rels', rels([['rId1', 'drawing', '../drawings/drawing1.xml']])],
      ['xl/drawings/drawing1.xml', XML + `<xdr:wsDr xmlns:xdr="${O}drawingml/2006/spreadsheetDrawing" xmlns:a="${O}drawingml/2006/main" xmlns:r="${REL}">${pics.map(([p, i, c], n) => {
        const k = Math.min(80 / p.h, 84 / p.w), w = Math.round(p.w * k) * PX, h = Math.round(p.h * k) * PX; // fits inside its cell, in its own shape
        return `<xdr:twoCellAnchor editAs="oneCell"><xdr:from><xdr:col>${c}</xdr:col><xdr:colOff>${4 * PX}</xdr:colOff><xdr:row>${i + 1}</xdr:row><xdr:rowOff>${4 * PX}</xdr:rowOff></xdr:from><xdr:to><xdr:col>${c}</xdr:col><xdr:colOff>${4 * PX + w}</xdr:colOff><xdr:row>${i + 1}</xdr:row><xdr:rowOff>${4 * PX + h}</xdr:rowOff></xdr:to><xdr:pic><xdr:nvPicPr><xdr:cNvPr id="${n + 2}" name="Photo ${n + 1}" descr="${x(rows[i][1])}"/><xdr:cNvPicPr><a:picLocks noChangeAspect="1"/></xdr:cNvPicPr></xdr:nvPicPr><xdr:blipFill><a:blip r:embed="rId${media.indexOf(p) + 1}"/><a:stretch><a:fillRect/></a:stretch></xdr:blipFill><xdr:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="${w}" cy="${h}"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></xdr:spPr></xdr:pic><xdr:clientData/></xdr:twoCellAnchor>`;
      }).join('')}</xdr:wsDr>`],
      ['xl/drawings/_rels/drawing1.xml.rels', rels(media.map((p, n) => [`rId${n + 1}`, 'image', `../media/image${n + 1}.jpeg`]))],
      ...media.map((p, n) => [`xl/media/image${n + 1}.jpeg`, p.jpg]));
  }
  return zipStore(files.map(([n, d]) => [n, typeof d === 'string' ? enc.encode(d) : d]));
}
/** A photo as the player gave it, as a JPEG that Excel and Google Sheets can show. Nothing when it cannot be read, such as a photo kept on another website. */
async function photoJpg(src) {
  try {
    const blob = await (await fetch(src)).blob(), u = URL.createObjectURL(blob), img = new Image(); img.src = u;
    try { await img.decode(); } finally { URL.revokeObjectURL(u); }
    const W = img.naturalWidth, H = img.naturalHeight; if (!W || !H) return null;
    const k = Math.min(1, 480 / Math.max(W, H)), c = document.createElement('canvas'); c.width = Math.round(W * k); c.height = Math.round(H * k);
    const g = c.getContext('2d'); g.fillStyle = '#FFF'; g.fillRect(0, 0, c.width, c.height); g.drawImage(img, 0, 0, c.width, c.height);
    const out = await new Promise(r => c.toBlob(r, 'image/jpeg', .9));
    return { jpg: new Uint8Array(await out.arrayBuffer()), w: c.width, h: c.height };
  } catch { return null; }
}
/** The final result as an Excel file with photos. list: [photo address or nothing, player, team logo address or nothing, team it was sold to, sold price, base price], in the order to show. */
async function resultFile(file, list, b) {
  const text = b.textContent, out = [], logos = new Map(); let none = 0; b.disabled = true; b.textContent = 'Preparing…';
  try {
    for (const [src, name, logo, ...row] of list) {
      const pic = src ? await photoJpg(src) : null; if (!pic) none++;
      if (logo && !logos.has(logo)) logos.set(logo, await photoJpg(logo));
      out.push([pic, name, logos.get(logo) || null, ...row]);
    }
    const a = document.createElement('a'); a.href = URL.createObjectURL(xlsxFile(['Photo', 'Player', 'Team Logo', 'Sold To (Team)', 'Sold Price', 'Base Price'], out, [30, 13, 28, 14, 14])); a.download = file + '.xlsx'; a.click(); setTimeout(() => URL.revokeObjectURL(a.href), 5000);
    toast('Final result downloaded: ' + list.length + ' player(s)' + (none === list.length ? ', none of them has a photo.' : none ? ', ' + none + ' of them had no photo.' : ' with photos.') + ' The file opens in Excel and Google Sheets.');
  } catch { toast('The file could not be made. Please try again.', true); }
  b.disabled = false; b.textContent = text;
}
/** Players list: tick players, then download them or put them in Google Sheets. Each tick box holds its row (name, base price, sold price, team) in data-row. */
function pickTools(sel = null) {
  const all = $('#pkAll'), boxes = $$('.pk'); if (!all) return;
  const on = () => boxes.filter(b => b.checked), safe = v => { v = String(v ?? '').replace(/[\t\r\n]+/g, ' '); return /^[=+\-@]/.test(v) ? "'" + v : v; };
  const rows = () => [['Name', 'Base Price', 'Sold Price', 'Team'], ...on().map(b => JSON.parse(b.dataset.row))];
  const show = () => { const n = on().length; $('#pkN').textContent = n ? n + ' selected' : ''; $('#pkDown').disabled = $('#pkSheet').disabled = !n; all.checked = n > 0 && n === boxes.length; };
  const set = (b, v) => { b.checked = v; if (sel) sel[v ? 'add' : 'delete'](b.value); };
  boxes.forEach(b => { if (sel) b.checked = sel.has(b.value); b.onchange = () => { set(b, b.checked); show(); }; });
  all.onchange = () => { const v = all.checked; boxes.forEach(b => set(b, v)); show(); };
  $('#pkDown').onclick = async e => {
    const b = e.currentTarget, list = on(), out = []; let none = 0; b.disabled = true; b.textContent = 'Preparing…';
    try {
      for (const box of list) { const src = box.closest('tr')?.querySelector('img.avatar')?.src, pic = src ? await photoJpg(src) : null; if (!pic) none++; out.push([pic, ...JSON.parse(box.dataset.row)]); }
      const a = document.createElement('a'); a.href = URL.createObjectURL(xlsxFile(['Photo', 'Name', 'Base Price', 'Sold Price', 'Team'], out)); a.download = all.dataset.file + '.xlsx'; a.click(); setTimeout(() => URL.revokeObjectURL(a.href), 5000);
      toast(list.length + ' player(s) downloaded' + (none === list.length ? '. None of them has a photo.' : none ? '. ' + none + ' of them had no photo.' : ' with photos.') + ' The file opens in Excel and Google Sheets.');
    } catch { toast('The file could not be made. Please try again.', true); }
    b.textContent = '⬇ Download with photos'; show();
  };
  $('#pkSheet').onclick = async () => {
    const text = rows().map(r => r.map(safe).join('\t')).join('\n');
    try { await navigator.clipboard.writeText(text); } catch { const x = document.createElement('textarea'); x.value = text; (document.querySelector('dialog[open]') || document.body).appendChild(x); x.select(); const ok = document.execCommand('copy'); x.hidden = true; if (!ok) return toast('Could not copy. Use Download instead.', true); }
    if (await sure('A new Google Sheet opens. Click the first cell and press Ctrl+V. On a phone, tap and hold the cell, then tap Paste. Photos are not copied: for those, use Download with photos.', 'Open Google Sheets', { title: on().length + ' player(s) copied', no: 'Close' })) window.open('https://sheets.new', '_blank', 'noopener');
  };
  show();
}
document.addEventListener('DOMContentLoaded', () => pickTools());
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
      if (r.status === 404 && !document.body.classList.contains('ovl')) return location.reload(); // the auction was deleted: show that, but never on the live video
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

/** Edit a photo: move, zoom, rotate or replace it. Gives the new picture as a blob, or null. max: longest side to keep. */
async function editPhoto(src, name, max) {
  const load = async blob => { const u = URL.createObjectURL(blob), i = new Image(); i.src = u; try { await i.decode(); } finally { URL.revokeObjectURL(u); } if (!i.naturalWidth) throw 0; return { img: i, jpg: blob.type === 'image/jpeg' }; };
  let pic; try { pic = await load(await (await fetch(src)).blob()); } catch { toast('This photo is kept on another website, so it cannot be edited here. Press Edit and choose the photo file first.', true); return null; }
  return new Promise(done => {
    const W = 540, H = 600, d = document.createElement('dialog'); d.className = 'pop ask pedit'; d.setAttribute('aria-labelledby', 'peT');
    d.innerHTML = `<h2 id="peT">Edit photo</h2><p class="muted small">${esc(name)}. Drag the photo to move it.</p><canvas width="${W}" height="${H}" tabindex="0" role="img" aria-label="Photo preview. Use the arrow keys to move the photo."></canvas>
      <label class="pe-z"><span>Zoom</span><input type="range" min="1" max="4" step=".01" value="1"></label>
      <div class="row pe-t"><button type="button" class="btn btn-sm btn-ghost" data-turn="3">↺ Turn left</button><button type="button" class="btn btn-sm btn-ghost" data-turn="1">↻ Turn right</button><label class="btn btn-sm btn-ghost">Choose another photo<input type="file" accept="image/*" hidden></label></div>
      <div class="pop-b"><button type="button" class="btn btn-ghost" data-no>Cancel</button><button type="button" class="btn" data-yes>Save photo</button></div>`;
    document.body.appendChild(d);
    const c = d.querySelector('canvas'), z = d.querySelector('[type=range]'); let turn = 0, x = 0, y = 0;
    const scale = () => { const i = pic.img, w = turn % 2 ? i.naturalHeight : i.naturalWidth, h = turn % 2 ? i.naturalWidth : i.naturalHeight, s = Math.max(W / w, H / h) * z.value, mx = Math.max(0, (w * s - W) / 2), my = Math.max(0, (h * s - H) / 2); x = Math.max(-mx, Math.min(mx, x)); y = Math.max(-my, Math.min(my, y)); return s; };
    const paint = (to = c, k = 1) => { const s = scale(), g = to.getContext('2d'), i = pic.img; g.setTransform(1, 0, 0, 1, 0, 0); g.clearRect(0, 0, to.width, to.height); g.setTransform(k, 0, 0, k, (W / 2 + x) * k, (H / 2 + y) * k); g.rotate(turn * Math.PI / 2); g.scale(s, s); g.imageSmoothingQuality = 'high'; g.drawImage(i, -i.naturalWidth / 2, -i.naturalHeight / 2, i.naturalWidth, i.naturalHeight); };
    const zoom = v => { const old = +z.value; z.value = v; x *= z.value / old; y *= z.value / old; paint(); };
    let at = 1; z.oninput = () => { x *= z.value / at; y *= z.value / at; at = +z.value; paint(); };
    c.onwheel = e => { e.preventDefault(); zoom(+z.value * (e.deltaY < 0 ? 1.08 : .93)); at = +z.value; };
    c.onpointerdown = e => { c.setPointerCapture(e.pointerId); const k = W / c.clientWidth; let px = e.clientX, py = e.clientY; c.onpointermove = m => { x += (m.clientX - px) * k; y += (m.clientY - py) * k; px = m.clientX; py = m.clientY; paint(); }; c.onpointerup = c.onpointercancel = () => { c.onpointermove = null; }; };
    c.onkeydown = e => { const m = { ArrowLeft: [-12, 0], ArrowRight: [12, 0], ArrowUp: [0, -12], ArrowDown: [0, 12] }[e.key]; if (m) { e.preventDefault(); x += m[0]; y += m[1]; paint(); } };
    d.querySelectorAll('[data-turn]').forEach(b => b.onclick = () => { turn = (turn + +b.dataset.turn) % 4; x = y = 0; paint(); });
    d.querySelector('[type=file]').onchange = async e => { const f = e.target.files[0]; if (!f) return; try { pic = await load(f); turn = x = y = 0; z.value = at = 1; paint(); } catch { toast('That image could not be read.', true); } };
    const end = v => { if (!d.isConnected) return; d.close(); d.remove(); done(v); };
    d.querySelector('[data-no]').onclick = () => end(null); d.onclose = d.oncancel = e => { if (e.target === d) end(null); };
    d.querySelector('[data-yes]').onclick = () => { const k = Math.max(240 / H, Math.min(max / H, 1 / scale())), o = document.createElement('canvas'); o.width = Math.round(W * k); o.height = Math.round(H * k); paint(o, k); o.toBlob(end, pic.jpg ? 'image/jpeg' : 'image/webp', .86); };
    paint(); d.showModal(); c.focus();
  });
}
document.addEventListener('click', async e => {
  const b = e.target.closest?.('[data-edit-photo]'); if (!b) return;
  const src = b.closest('.stage-player,tr')?.querySelector('img.stage-photo,img.avatar')?.src, id = +b.dataset.editPhoto; if (!src) return;
  const blob = await editPhoto(src, b.dataset.name, 900); if (!blob) return;
  const f = new FormData(); f.append('csrf', window.APP.csrf); f.append('do', 'photo'); f.append('id', id); f.append('photo', blob, 'photo');
  try {
    const r = await (await fetch(window.APP.base + '/players.php?t=' + b.dataset.t, { method: 'POST', body: f, credentials: 'same-origin' })).json(); if (!r.ok) throw new Error(r.error);
    if ($('#bidBox')) toast('Photo saved.'); else location.reload(); // the live page follows by itself
  } catch (ex) { toast(ex instanceof SyntaxError ? 'The photo could not be saved. Load the page again and retry.' : ex.message, true); }
});
/** Download a player's photo, for <button data-save-photo="Name"> beside it. WEBP and drawings become PNG, which every app opens. */
document.addEventListener('click', async e => {
  const b = e.target.closest?.('[data-save-photo]'); if (!b) return;
  const src = b.closest('.stage-player,tr,.su-row')?.querySelector('img.stage-photo,img.avatar,.avatar img')?.src; if (!src) return toast('This player has no photo.', true);
  const name = b.dataset.savePhoto.replace(/[\\/:*?"<>|]+/g, ' ').trim() || 'player';
  try {
    let blob = await (await fetch(src)).blob(); if (!blob.type.startsWith('image/')) throw 0;
    if (!/jpeg|png/.test(blob.type)) {
      const img = new Image(), u = URL.createObjectURL(blob); img.src = u; await img.decode();
      const c = document.createElement('canvas'); c.width = img.naturalWidth; c.height = img.naturalHeight; c.getContext('2d').drawImage(img, 0, 0); URL.revokeObjectURL(u);
      blob = await new Promise(r => c.toBlob(r, 'image/png'));
    }
    const a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = name + (blob.type === 'image/png' ? '.png' : '.jpg'); a.click(); setTimeout(() => URL.revokeObjectURL(a.href), 5000);
  } catch { window.open(src, '_blank', 'noopener'); } // a photo kept on another website opens in a new tab, to save from there
});

// Copy buttons: <button data-copy="#inputId">
document.addEventListener('click', e => {
  const b = e.target.closest('[data-copy]');
  if (!b) return;
  const el = document.querySelector(b.dataset.copy);
  navigator.clipboard.writeText(el.value || el.textContent).then(() => toast('Copied!'));
});

// The settings page: keep Save in view, and ask before leaving with unsaved changes.
document.addEventListener('DOMContentLoaded', () => { const f = $('form[data-settings]'); if (f) saveBar(f, f.dataset.settings === 'failed'); });
document.addEventListener('submit', e => { if (!e.defaultPrevented && editing) editing.done = true; });
document.addEventListener('click', async e => {
  const a = e.target.closest?.('a[href]'), me = unsaved();
  if (!a || !me || a.target === '_blank' || e.ctrlKey || e.metaKey || e.shiftKey || a.getAttribute('href').startsWith('#')) return;
  e.preventDefault(); if (await leaveOk()) { me.done = true; location.assign(a.href); }
});

// Ask first: data-confirm="What happens" on a form or on one of its buttons, with data-title, data-ok and data-bad for the popup.
document.addEventListener('submit', async e => {
  const form = e.target, b = e.submitter, d = b?.dataset.confirm ? b.dataset : form.dataset;
  if (!d.confirm) return;
  if (form.asked) { form.asked = false; return; }
  e.preventDefault();
  if (await sure(d.confirm, d.ok || 'Yes', { title: d.title || 'Are you sure?', bad: d.bad != null, word: d.word || '' })) { form.asked = true; form.requestSubmit(b); }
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

// Add and edit open in a popup on the same page: <a data-pop href="players.php?t=1&edit=5">. The server draws the popup; opening the address itself works too.
function openForm(d) {
  formPop(d, () => { d.remove(); if (/[?&](add|edit)=/.test(location.search)) history.replaceState(null, '', d.dataset.back); });
}
document.addEventListener('click', async e => {
  const a = e.target.closest('a[data-pop]'); if (!a || e.ctrlKey || e.metaKey || e.shiftKey) return;
  e.preventDefault(); if (a.dataset.busy) return; a.dataset.busy = 1;
  try {
    const r = await fetch(a.href, { credentials: 'same-origin' }), d = new DOMParser().parseFromString(await r.text(), 'text/html').querySelector('dialog.form-pop');
    if (!r.ok || !d) throw new Error('no form'); // logged out, or deleted meanwhile: the page itself explains it
    if (!$('dialog[open]')) { $$('dialog.form-pop').forEach(x => x.remove()); document.body.append(d); openForm(d); }
  } catch { location.assign(a.href); } finally { delete a.dataset.busy; }
});
document.addEventListener('DOMContentLoaded', () => {
  pinTabs(); showInstall(); const d = $('dialog.form-pop'); if (!d) return;
  openForm(d); const m = $('main .alert-ok'); if (m) toast(m.textContent.trim()); // the message on the page is behind the popup
});
