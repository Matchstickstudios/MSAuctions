// Lets the installed app open without internet. The newest page is always used when there is a connection.
const CACHE = 'strikebid-1', PAGE = './';
self.addEventListener('install', e => { self.skipWaiting(); e.waitUntil(caches.open(CACHE).then(c => c.addAll([PAGE, 'manifest.webmanifest', 'icon-192.png']))); });
self.addEventListener('activate', e => e.waitUntil(caches.keys()
  .then(all => Promise.all(all.filter(k => k.startsWith('strikebid-') && k !== CACHE).map(k => caches.delete(k)))) // other sites on this address keep theirs
  .then(() => self.clients.claim())));
self.addEventListener('fetch', e => {
  const r = e.request; if (r.method !== 'GET' || !r.url.startsWith(self.registration.scope)) return; // sign-ups and online saving go straight to the internet
  const key = r.mode === 'navigate' ? PAGE : r;
  let keep = Promise.resolve();
  const net = fetch(r).then(res => { if (res.ok) { const copy = res.clone(); keep = caches.open(CACHE).then(c => c.put(key, copy)); } return res; });
  e.waitUntil(net.then(() => keep).catch(() => {}));
  // A very slow connection: after 5 seconds the kept page is shown.
  e.respondWith(caches.match(key).then(kept => kept ? Promise.race([net, new Promise(done => setTimeout(done, 5000, kept))]).catch(() => kept) : net));
});
