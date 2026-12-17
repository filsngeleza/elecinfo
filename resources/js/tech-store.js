// Stockage local chiffré du portail technicien (M13).
// Les données et les saisies hors ligne sont chiffrées (AES-GCM 256) avec une clé générée sur l'appareil,
// non exportable, conservée dans IndexedDB : elles ne sont pas lisibles en clair dans le stockage du navigateur.
const DB_NAME = 'elecinfo-tech';
const DB_VERSION = 1;

function openDb() {
    return new Promise((resolve, reject) => {
        const req = indexedDB.open(DB_NAME, DB_VERSION);
        req.onupgradeneeded = () => {
            const db = req.result;
            for (const s of ['keys', 'kv', 'queue']) if (!db.objectStoreNames.contains(s)) db.createObjectStore(s);
        };
        req.onsuccess = () => resolve(req.result);
        req.onerror = () => reject(req.error);
    });
}

function tx(db, store, mode, fn) {
    return new Promise((resolve, reject) => {
        const t = db.transaction(store, mode);
        const s = t.objectStore(store);
        let out;
        Promise.resolve(fn(s)).then((r) => { out = r; });
        t.oncomplete = () => resolve(out);
        t.onerror = () => reject(t.error);
    });
}

const req = (r) => new Promise((resolve, reject) => { r.onsuccess = () => resolve(r.result); r.onerror = () => reject(r.error); });

export async function createStore() {
    const db = await openDb();
    let key = await tx(db, 'keys', 'readonly', (s) => req(s.get('main')));
    if (!key) {
        key = await crypto.subtle.generateKey({ name: 'AES-GCM', length: 256 }, false, ['encrypt', 'decrypt']);
        await tx(db, 'keys', 'readwrite', (s) => req(s.put(key, 'main')));
    }
    const enc = new TextEncoder();
    const dec = new TextDecoder();
    const seal = async (value) => {
        const iv = crypto.getRandomValues(new Uint8Array(12));
        const data = await crypto.subtle.encrypt({ name: 'AES-GCM', iv }, key, enc.encode(JSON.stringify(value)));
        return { iv, data };
    };
    const open = async (box) => (box ? JSON.parse(dec.decode(await crypto.subtle.decrypt({ name: 'AES-GCM', iv: box.iv }, key, box.data))) : null);

    return {
        async get(k) { return open(await tx(db, 'kv', 'readonly', (s) => req(s.get(k)))); },
        async set(k, v) { const box = await seal(v); await tx(db, 'kv', 'readwrite', (s) => req(s.put(box, k))); },
        // File d'attente des saisies : chaque saisie porte un identifiant unique (anti-doublon côté serveur).
        async enqueue(op) { const box = await seal(op); await tx(db, 'queue', 'readwrite', (s) => req(s.put(box, op.uuid))); },
        async queued() {
            const boxes = await tx(db, 'queue', 'readonly', (s) => req(s.getAll()));
            const ops = await Promise.all(boxes.map(open));
            return ops.sort((a, b) => (a.at < b.at ? -1 : a.at > b.at ? 1 : 0));
        },
        async dequeue(uuid) { await tx(db, 'queue', 'readwrite', (s) => req(s.delete(uuid))); },
        async wipe() {
            await tx(db, 'kv', 'readwrite', (s) => req(s.clear()));
            await tx(db, 'queue', 'readwrite', (s) => req(s.clear()));
        },
    };
}

// Compression d'une photo sur l'appareil : JPEG de 1600 px au plus, qualité réduite jusqu'à passer sous 480 Ko.
export async function compressPhoto(file, maxBytes = 480 * 1024) {
    const bitmap = await createImageBitmap(file);
    let scale = Math.min(1, 1600 / Math.max(bitmap.width, bitmap.height));
    const canvas = document.createElement('canvas');
    for (let attempt = 0; attempt < 8; attempt++) {
        canvas.width = Math.round(bitmap.width * scale);
        canvas.height = Math.round(bitmap.height * scale);
        canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        for (const q of [0.8, 0.7, 0.6, 0.5, 0.4]) {
            const url = canvas.toDataURL('image/jpeg', q);
            if ((url.length - 23) * 0.75 < maxBytes) return url;
        }
        scale *= 0.75;
    }
    throw new Error('Photo trop lourde.');
}
