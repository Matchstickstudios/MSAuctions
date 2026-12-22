// Matchstick Auctions: player sign-up on Appwrite Cloud.
// Runs as an Appwrite Function (Node.js 22, entrypoint index.js, no build command, execute access: Any).
// It is the only door to the data: the tables and the picture bucket have no public access at all.
//   Scopes:    databases, tables, columns, indexes, rows, buckets and files, each read + write.
//   Organiser: a user with the label "organiser" (Auth > Users > the user > Labels). Labels can only be set in the console.
// Players can call: info, start, status, submit. Everything else needs the organiser's login.
const API = process.env.APPWRITE_FUNCTION_API_ENDPOINT, PROJECT = process.env.APPWRITE_FUNCTION_PROJECT_ID;
const DB = 'msauctions', PICS = 'signups', TAKEN = ['submitted', 'approved'];

class Stop extends Error { constructor(message, code = '') { super(message); this.code = code; } } // a message the visitor may see
const str = v => (typeof v === 'string' || typeof v === 'number' ? String(v).trim() : '');
const hex = (v, n) => typeof v === 'string' && v.length === n && /^[0-9a-f]+$/.test(v);

async function call(key, method, path, body, raw) {
  const headers = { 'X-Appwrite-Project': PROJECT, ...key }, form = body instanceof FormData;
  if (body && !form) headers['Content-Type'] = 'application/json';
  const r = await fetch(API + path, { method, headers, body: !body || form ? body : JSON.stringify(body) });
  if (raw && r.ok) return Buffer.from(await r.arrayBuffer());
  const text = await r.text(); let d = null; try { d = text ? JSON.parse(text) : null; } catch { /* not JSON */ }
  if (!r.ok) { const e = new Error(`${method} ${path.split('?')[0].replace(/[0-9a-f]{32}/g, '…')}: ${r.status} ${d?.type || ''} ${d?.message || ''}`); e.status = r.status; e.type = d?.type || ''; throw e; }
  return d;
}

module.exports = async ({ req, res, error }) => {
  const key = { 'X-Appwrite-Key': req.headers['x-appwrite-key'] || '' };
  const api = (method, path, body, raw) => call(key, method, path, body, raw);
  const ifMissing = v => e => { if (e.status === 404) return v; throw e; };
  const rows = t => `/tablesdb/${DB}/tables/${t}/rows`;
  const row = (t, id) => api('GET', `${rows(t)}/${id}`).catch(ifMissing(null));
  const add = (t, id, data) => api('POST', rows(t), { rowId: id, data });
  const patch = (t, id, data) => api('PATCH', `${rows(t)}/${id}`, { data });
  const drop = (t, id) => api('DELETE', `${rows(t)}/${id}`).catch(ifMissing(null));
  const list = (t, ...q) => api('GET', `${rows(t)}?` + q.map((x, i) => `queries[${i}]=` + encodeURIComponent(JSON.stringify(x))).join('&'));
  const eq = (attribute, v) => ({ method: 'equal', attribute, values: [v] }), limit = n => ({ method: 'limit', values: [n] });
  const files = `/storage/buckets/${PICS}/files`;
  const dropPic = id => api('DELETE', `${files}/${id}`).catch(ifMissing(null));

  /** Save a JPEG sent as base64. The same name replaces the picture from an earlier try. */
  async function savePic(id, b64, what) {
    const bytes = typeof b64 === 'string' && b64.length < 1500000 ? Buffer.from(b64, 'base64') : null;
    if (!bytes || bytes.length < 100 || bytes.length > 1048576 || bytes[0] !== 0xFF || bytes[1] !== 0xD8 || bytes[2] !== 0xFF) throw new Stop(`Please add ${what}.`);
    const send = () => { const f = new FormData(); f.append('fileId', id); f.append('file', new Blob([bytes], { type: 'image/jpeg' }), id + '.jpg'); return api('POST', files, f); };
    await send().catch(async e => { if (e.status !== 409) throw e; await dropPic(id); return send(); });
  }

  /* One payment and one mobile number can register one player per auction. The claim's ID makes that certain:
     Appwrite refuses a second row with the same ID, even when two players send at the same moment. */
  const claimId = (kind, s, v) => `${kind}-${s.auction}-${v}`; // u = payment ID, p = phone
  async function claim(kind, s, v, message) {
    const id = claimId(kind, s, v), take = () => add('claims', id, { signup: s.$id });
    try { await take(); return; } catch (e) { if (e.status !== 409) throw e; }
    const c = await row('claims', id);
    if (c?.signup === s.$id) return;
    if (c) { // is it still in use, or left over from a try that failed half-way?
      const o = await row('signups', c.signup), used = o && TAKEN.includes(o.status) && (kind === 'u' ? o.utr : o.phone) === v;
      if (used || Date.now() - Date.parse(c.$createdAt) < 120000) throw new Stop(message, 'taken');
      await drop('claims', id);
    }
    await take().catch(e => { throw e.status === 409 ? new Stop(message, 'taken') : e; });
  }
  async function release(kind, s, v) { if (!v) return; const id = claimId(kind, s, v), c = await row('claims', id); if (c?.signup === s.$id) await drop('claims', id); }
  const UTR_USED = 'This Payment ID has already been used. If this is your payment, please contact the organiser.', PHONE_USED = 'This mobile number is already registered for this auction.';
  async function claimBoth(s, utr) {
    if (utr) await claim('u', s, utr, UTR_USED);
    try { await claim('p', s, s.phone, PHONE_USED); } catch (e) { await release('u', s, utr); throw e; }
  }

  const auction = async id => (hex(id, 16) ? row('auctions', id) : null);
  const signup = async token => (hex(token, 32) ? row('signups', token) : null);

  async function organiser(jwt) {
    let u = null;
    if (typeof jwt === 'string' && jwt && jwt.length < 5000) u = await call({ 'X-Appwrite-JWT': jwt }, 'GET', '/account').catch(e => { if (e.status >= 500 || !e.status) throw e; return null; });
    if (!u?.$id) throw new Stop('Please log in again.', 'login');
    if (!u.labels?.includes('organiser')) throw new Stop('This login is not the organiser. In Appwrite, open Auth > Users > your user and add the label "organiser".', 'not_organiser');
  }

  /** First use: make the private tables and the picture bucket. Safe to repeat. */
  async function setup() {
    const exists = e => { if (e.status !== 409) throw e; };
    const text = (k, size) => ({ key: k, type: 'varchar', size, required: false }), of = type => k => ({ key: k, type, required: false }), int = of('integer'), bool = of('boolean');
    const tables = {
      auctions: [[text('name', 150), text('sport', 30), text('venue', 200), text('date', 40), int('fee'), text('upi', 100), bool('open')], []],
      signups: [[text('auction', 16), text('info', 3000), text('phone', 10), int('fee'), text('utr', 12), text('proof', 36), text('status', 12), text('note', 200), int('tries')], [{ key: 'auction', type: 'key', attributes: ['auction'] }]],
      claims: [[text('signup', 32)], []],
    };
    await api('POST', '/tablesdb', { databaseId: DB, name: 'Matchstick Auctions' }).catch(exists);
    for (const [id, [columns, indexes]] of Object.entries(tables)) await api('POST', `/tablesdb/${DB}/tables`, { tableId: id, name: id, permissions: [], rowSecurity: false, columns, indexes }).catch(exists);
    await api('POST', '/storage/buckets', { bucketId: PICS, name: 'Sign-up pictures', permissions: [], fileSecurity: false, maximumFileSize: 1048576, allowedFileExtensions: ['jpg'] }).catch(exists);
    for (let i = 0; i < 8; i++) {
      const all = await Promise.all(Object.keys(tables).map(id => api('GET', `/tablesdb/${DB}/tables/${id}`)));
      if (all.every((t, n) => { const [c, x] = Object.values(tables)[n]; return t.columns.length >= c.length && t.indexes.length >= x.length && [...t.columns, ...t.indexes].every(z => z.status === 'available'); })) return;
      await new Promise(r => setTimeout(r, 1000));
    }
    throw new Stop('Appwrite is still preparing the database. Please try again in a minute.', 'preparing');
  }

  const view = r => { const { name, role, extra, stats, consent, age, city } = JSON.parse(r.info); return { id: r.$id, auction: r.auction, name, role, extra, stats, consent, age, city, phone: r.phone, fee: r.fee, utr: r.utr, proof: r.proof, status: r.status, note: r.note || '' }; };
  const pub = a => ({ id: a.$id, name: a.name, sport: a.sport, venue: a.venue, date: a.date, fee: a.fee, upi: a.upi, open: a.open });

  const players = {
    async where() { return { endpoint: API, project: PROJECT }; }, // where the organiser logs in; both are public
    // What the shared link shows.
    async info(q) { const a = await auction(q.auction); if (!a) return null; const { upi, id, ...rest } = pub(a); return rest; },
    // Step 1: details and photo. The player's browser makes the private token, so sending twice saves once.
    async start(q) {
      const p = q.p && typeof q.p === 'object' ? q.p : {}, a = await auction(q.auction);
      if (!a?.open) throw new Stop('Registration is closed. Please contact the organiser.');
      if (!hex(q.token, 32)) throw new Stop('Please reload the page and try again.');
      const name = str(p.name), role = str(p.role), city = str(p.city), age = str(p.age); let phone = str(p.phone).replace(/\D/g, '');
      if (!name || name.length > 120) throw new Stop('Please enter your full name.');
      if (!role || role.length > 40) throw new Stop('Please choose your role.');
      phone = phone.replace(/^(0|91)(?=\d{10}$)/, '');
      if (!/^[6-9]\d{9}$/.test(phone)) throw new Stop('Please enter a valid 10-digit mobile number.');
      if (age && !/^\d{1,2}$/.test(age)) throw new Stop('Please enter a valid age.');
      if (typeof p.consent !== 'boolean') throw new Stop('Please answer the consent question.');
      const flat = v => { if (v == null) return {}; if (typeof v !== 'object' || Array.isArray(v) || JSON.stringify(v).length > 800 || Object.values(v).some(x => x && typeof x === 'object')) throw new Stop('Some details are too long.'); return v; };
      const info = JSON.stringify({ name, role, extra: flat(p.extra), stats: flat(p.stats), consent: p.consent, age: age ? +age : null, city });
      if (city.length > 100 || info.length > 3000) throw new Stop('Some details are too long.');
      const old = await signup(q.token);
      if (old) { if (old.auction !== a.$id) throw new Stop('Please reload the page and try again.'); return true; }
      const c = await row('claims', claimId('p', { auction: a.$id }, phone)), held = c && await signup(c.signup);
      if (held && TAKEN.includes(held.status) && held.phone === phone) throw new Stop(PHONE_USED);
      // Stops someone flooding the list.
      const count = async (...x) => (await list('signups', eq('auction', a.$id), ...x, limit(1))).total;
      if (await count() >= 2000 || await count({ method: 'greaterThan', attribute: '$createdAt', values: [new Date(Date.now() - 3600000).toISOString()] }) >= 300) throw new Stop('Too many sign-ups right now. Please try again later or contact the organiser.');
      await savePic(q.token + '-p', q.photo, 'your photo');
      await add('signups', q.token, { auction: a.$id, info, phone, fee: a.fee, status: 'started', note: '', tries: 0 }).catch(e => { if (e.status !== 409) throw e; });
      return true;
    },
    // The player's own page. Whoever has the private link sees only this one sign-up.
    async status(q) {
      const s = await signup(q.token), a = s && await auction(s.auction); if (!a) return null;
      return { auction: s.auction, name: JSON.parse(s.info).name, status: s.status, note: s.note || '', fee: s.fee, utr: s.utr, upi: a.upi };
    },
    // Step 2: the payment details (or just finish, when there is no fee) for the organiser to check.
    async submit(q) {
      const s = await signup(q.token), utr = s?.fee > 0 ? str(q.utr).replace(/\s/g, '') : null; let proof = null;
      if (!s) throw new Stop('This registration was not found. Please contact the organiser.');
      if (!['started', 'rejected'].includes(s.status)) return true; // already sent
      if (s.tries >= 30) throw new Stop('Too many attempts. Please contact the organiser.');
      if (s.fee > 0 && !/^\d{12}$/.test(utr)) throw new Stop('That does not look like a Payment ID. Enter the 12-digit UPI transaction ID (UTR) shown in your payment app.');
      await claimBoth(s, utr);
      if (s.fee > 0) {
        proof = `${s.$id}-${s.tries}`;
        try { await savePic(proof, q.proof, 'a screenshot of your payment'); } catch (e) { await release('u', s, utr); await release('p', s, s.phone); throw e; }
      }
      await patch('signups', s.$id, { status: 'submitted', note: '', tries: s.tries + 1, utr, proof });
      if (s.proof && s.proof !== proof) await dropPic(s.proof);
      if (s.utr && s.utr !== utr) await release('u', s, s.utr);
      return true;
    },
  };

  const admin = {
    async load(q) {
      const get = () => list('auctions', { method: 'orderDesc', attribute: '$createdAt' }, limit(200));
      const all = await get().catch(async e => { if (e.status !== 404) throw e; await setup(); return get(); });
      const a = hex(q.auction, 16) && all.rows.some(x => x.$id === q.auction);
      const s = a ? (await list('signups', eq('auction', q.auction), { method: 'orderAsc', attribute: '$createdAt' }, limit(2500))).rows : [];
      return { auctions: all.rows.map(pub), signups: s.map(view) };
    },
    async save(q) {
      const v = q.v && typeof q.v === 'object' ? q.v : {}, d = {};
      for (const [k, n] of [['name', 150], ['sport', 30], ['venue', 200], ['date', 40]]) if (k in v) d[k] = str(v[k]).slice(0, n);
      if ('open' in v) d.open = v.open === true;
      if ('fee' in v) {
        d.fee = v.fee; d.upi = str(v.upi);
        if (!Number.isInteger(d.fee) || d.fee < 0 || d.fee > 100000) throw new Stop('Enter a fee between 0 and 1,00,000.');
        if ((d.fee || d.upi) && (d.upi.length > 100 || !/^[a-zA-Z0-9._-]{2,}@[a-zA-Z][a-zA-Z0-9.-]+$/.test(d.upi))) throw new Stop('This UPI ID does not look right. It should look like name@bank.');
      }
      if (q.auction) { if (!await auction(q.auction)) throw new Stop('This link was not found.'); await patch('auctions', q.auction, d); return q.auction; }
      if (!d.name || !('fee' in d)) throw new Stop('Enter the auction name and the fee.');
      const id = require('crypto').randomBytes(8).toString('hex');
      await add('auctions', id, { sport: 'cricket', venue: '', date: '', ...d, open: true }); return id;
    },
    async decide(q) {
      const s = await signup(q.token), ok = q.status === 'approved';
      if (!s || s.status !== q.from) throw new Stop('This sign-up changed in the meantime. Please look again.');
      if (ok ? s.status === 'approved' : q.status !== 'rejected' || s.status !== 'submitted') throw new Stop('This sign-up cannot be changed like that.');
      const note = ok ? '' : str(q.note).slice(0, 200);
      if (ok) await claimBoth(s, s.utr).catch(e => { throw e.code === 'taken' ? new Stop('Another player in this auction already has this Payment ID or mobile number.') : e; });
      else if (!note) throw new Stop('Enter a reason for the player.');
      const r = await patch('signups', s.$id, { status: q.status, note });
      if (!ok) { await release('u', s, s.utr); await release('p', s, s.phone); }
      return view(r);
    },
    async remove(q) {
      const s = await signup(q.token); if (!s) return true;
      await dropPic(s.$id + '-p'); if (s.proof) await dropPic(s.proof);
      await release('u', s, s.utr); await release('p', s, s.phone);
      await drop('signups', s.$id); return true;
    },
    async pic(q) {
      if (typeof q.id !== 'string' || !/^[0-9a-f]{32}-(p|\d{1,2})$/.test(q.id)) throw new Stop('Picture not found.');
      const b = await api('GET', `${files}/${q.id}/view`, null, true).catch(ifMissing(null));
      if (!b) throw new Stop('Picture not found.'); return b.toString('base64');
    },
  };

  // Always answers 200 with ok true/false: Appwrite may replace error answers with a page of its own.
  // Any website may call this, because access is decided by the private link or the organiser's login, never by the site.
  const send = o => res.text(JSON.stringify(o), 200, { 'content-type': 'application/json; charset=utf-8', 'access-control-allow-origin': '*', 'cache-control': 'no-store', 'x-content-type-options': 'nosniff' });
  if (req.method !== 'POST') return send({ ok: true, data: 'Matchstick Auctions sign-up is running.' });
  try {
    let q; try { q = JSON.parse(req.bodyText); } catch { q = null; }
    const own = o => typeof q?.do === 'string' && Object.hasOwn(o, q.do) && o[q.do];
    if (own(players)) return send({ ok: true, data: await own(players)(q) });
    if (!own(admin)) throw new Stop('Unknown request.');
    await organiser(q.jwt);
    return send({ ok: true, data: await own(admin)(q) });
  } catch (e) {
    if (e instanceof Stop) return send({ ok: false, error: e.message, code: e.code });
    error(e.message); // seen only in the Appwrite console
    if (e.status === 401 && /scope/i.test(e.message)) return send({ ok: false, error: 'The Appwrite function is missing a permission. Open Functions > Settings > Scopes and add all the scopes in the setup steps.', code: 'scopes' });
    return send({ ok: false, error: 'Something went wrong. Please try again.', code: 'server' });
  }
};
