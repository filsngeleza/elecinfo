// Service worker ELECINFO : page hors ligne de secours et cache des ressources statiques.
// Les pages et formulaires du site ne sont jamais mis en cache. Seule exception : l'application du portail technicien
// (son écran, sans données : les missions sont conservées chiffrées par l'application) et les documents qu'il a préparés.
const CACHE = 'elecinfo-v2';
const DOC_CACHE = 'elecinfo-tech-docs'; // documents des missions, préparés par le technicien (M13)
const TECH_SHELL = '/technicien';
const OFFLINE = '/offline';
const PRECACHE = [OFFLINE, '/brand/elecinfo_symbole_fond-sombre.svg', '/icons/favicon.svg'];

self.addEventListener('install', (e) => {
    e.waitUntil(caches.open(CACHE).then((c) => c.addAll(PRECACHE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (e) => {
    e.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== CACHE && k !== DOC_CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim()));
});

self.addEventListener('fetch', (e) => {
    const req = e.request;
    if (req.method !== 'GET') return;
    const url = new URL(req.url);
    if (url.origin !== location.origin) return;

    if (req.mode === 'navigate' && url.pathname === TECH_SHELL) {
        e.respondWith(fetch(req).then((res) => {
            if (res.ok && !res.redirected) { const copy = res.clone(); caches.open(CACHE).then((c) => c.put(TECH_SHELL, copy)); }
            return res;
        }).catch(() => caches.match(TECH_SHELL).then((hit) => hit || caches.match(OFFLINE))));
        return;
    }
    if (url.pathname.startsWith('/documents/')) {
        e.respondWith(fetch(req).catch(() => caches.open(DOC_CACHE).then((c) => c.match(req.url))));
        return;
    }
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
