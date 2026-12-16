// Service worker ELECINFO : page hors ligne de secours et cache des ressources statiques.
// Les pages et formulaires ne sont jamais mis en cache (données toujours à jour, aucune donnée personnelle stockée).
const CACHE = 'elecinfo-v1';
const OFFLINE = '/offline';
const PRECACHE = [OFFLINE, '/brand/elecinfo_symbole_fond-sombre.svg', '/icons/favicon.svg'];

self.addEventListener('install', (e) => {
    e.waitUntil(caches.open(CACHE).then((c) => c.addAll(PRECACHE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (e) => {
    e.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim()));
});

self.addEventListener('fetch', (e) => {
    const req = e.request;
    if (req.method !== 'GET') return;
    const url = new URL(req.url);
    if (url.origin !== location.origin) return;

    if (req.mode === 'navigate') {
        e.respondWith(fetch(req).catch(() => caches.match(OFFLINE)));
        return;
    }
    if (url.pathname.startsWith('/build/') || url.pathname.startsWith('/brand/') || url.pathname.startsWith('/icons/')) {
        e.respondWith(caches.match(req).then((hit) => hit || fetch(req).then((res) => {
            if (res.ok) { const copy = res.clone(); caches.open(CACHE).then((c) => c.put(req, copy)); }
            return res;
        })));
    }
});
