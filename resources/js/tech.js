import Alpine from 'alpinejs';
import { createStore, compressPhoto } from './tech-store';

const DOC_CACHE = 'elecinfo-tech-docs';
const csrf = () => document.querySelector('meta[name="csrf-token"]').content;
const uuid = () => (crypto.randomUUID ? crypto.randomUUID() : ([1e7] + -1e3 + -4e3 + -8e3 + -1e11).replace(/[018]/g, (c) => (c ^ (crypto.getRandomValues(new Uint8Array(1))[0] & (15 >> (c / 4)))).toString(16)));

Alpine.data('techApp', (userId) => ({
    store: null, data: null, online: navigator.onLine, syncing: false, pending: 0, messages: [],
    view: 'missions', current: null, sheet: null, form: {}, docsReady: false,
    statusLabels: {}, signing: false,

    async init() {
        this.store = await createStore();
        window.addEventListener('online', () => { this.online = true; this.refresh(); });
        window.addEventListener('offline', () => { this.online = false; });
        const snap = await this.store.get('snapshot');
        if (snap && snap.user.id === userId) this.data = snap;
        this.docsReady = !!(await this.store.get('docs-ready-' + userId));
        await this.countPending();
        await this.refresh();
        setInterval(() => this.online && this.refresh(), 5 * 60 * 1000);
    },

    async countPending() { this.pending = (await this.store.queued()).filter((o) => o.user === userId).length; },

    flash(text, kind = 'ok') { this.messages.push({ id: uuid(), text, kind }); setTimeout(() => this.messages.shift(), 6000); },

    async refresh() {
        if (!navigator.onLine) return;
        await this.sync();
        try {
            const res = await fetch('/technicien/api/donnees', { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (res.status === 401 || res.status === 419) return this.flash('Session expirée : reconnectez-vous. Vos saisies sont conservées.', 'warn');
            if (!res.ok) return;
            this.data = await res.json();
            this.statusLabels = this.data.statuses;
            await this.store.set('snapshot', this.data);
            if (this.current) this.current = this.data.missions.find((m) => m.id === this.current.id) || null;
        } catch (e) { /* hors connexion : on garde la dernière copie */ }
    },

    // Envoie les saisies en attente, dans l'ordre ; une saisie n'est retirée qu'une fois traitée par le serveur.
    async sync() {
        if (this.syncing || !navigator.onLine) return;
        this.syncing = true;
        try {
            const ops = (await this.store.queued()).filter((o) => o.user === userId);
            for (let i = 0; i < ops.length; i += 20) {
                const batch = ops.slice(i, i + 20);
                const res = await fetch('/technicien/api/sync', {
                    method: 'POST', credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
                    body: JSON.stringify({ ops: batch.map(({ uuid, type, at, data }) => ({ uuid, type, at, data })) }),
                });
                if (res.status === 401 || res.status === 419) { this.flash('Session expirée : reconnectez-vous pour envoyer vos saisies.', 'warn'); break; }
                if (!res.ok) break;
                for (const r of (await res.json()).results) {
                    await this.store.dequeue(r.uuid);
                    if (r.result === 'rejected') this.flash('Saisie refusée : ' + r.message, 'error');
                }
            }
        } catch (e) { /* réseau coupé pendant l'envoi : les saisies restent en attente */ }
        this.syncing = false;
        await this.countPending();
    },

    async push(type, data, okText) {
        await this.store.enqueue({ uuid: uuid(), user: userId, type, at: new Date().toISOString(), data });
        await this.countPending();
        this.flash(navigator.onLine ? okText : okText + ' (envoi au retour du réseau)');
        await this.refresh();
    },

    missionsOf(day) {
        const list = this.data?.missions || [];
        const today = new Date().toISOString().slice(0, 10);
        return day === 'today'
            ? list.filter((m) => !m.scheduled_at || m.scheduled_at.slice(0, 10) <= today)
            : list.filter((m) => m.scheduled_at && m.scheduled_at.slice(0, 10) > today);
    },

    planning() {
        const items = [];
        for (const m of this.data?.missions || []) if (m.scheduled_at) items.push({ date: m.scheduled_at.slice(0, 10), time: m.scheduled_at.slice(11, 16), label: m.reference + ' · ' + m.title, kind: 'Intervention' });
        for (const t of this.data?.tasks || []) items.push({ date: t.start, time: '', label: t.name + ' (jusqu\'au ' + t.end.split('-').reverse().join('/') + ')', kind: t.project });
        return items.sort((a, b) => (a.date + a.time).localeCompare(b.date + b.time));
    },

    open(m) { this.current = m; this.view = 'mission'; this.sheet = null; window.scrollTo(0, 0); },
    sheetOpen(name) { this.sheet = name; this.form = {}; if (name === 'sign') this.$nextTick(() => this.initPad()); },

    setStatus(status) { this.push('status', { ticket_id: this.current.id, status, note: this.form.note || null }, 'Statut mis à jour'); this.sheet = null; },
    clock(kind) { this.push(kind, { ticket_id: this.current.id }, kind === 'clock_in' ? 'Début de mission pointé' : 'Fin de mission pointée'); },
    saveNote() { if (this.form.note) this.push('note', { ticket_id: this.current.id, note: this.form.note }, 'Note enregistrée'); this.sheet = null; },
    saveReport() { if (this.form.report) this.push('report', { ticket_id: this.current.id, report: this.form.report }, 'Rapport enregistré'); this.sheet = null; },
    saveMaterial() {
        this.push('material', { ticket_id: this.current.id, price_item_id: this.form.price_item_id || null, description: this.form.description || null, quantity: this.form.quantity, unit: this.form.unit || 'u' }, 'Matériel déclaré');
        this.sheet = null;
    },
    saveIncident() {
        this.push('incident', { ticket_id: this.current?.id || null, type: this.form.type, severity: this.form.severity || 'medium', description: this.form.description }, this.form.type === 'safety' ? 'Incident de sécurité signalé : le responsable technique est prévenu' : 'Incident signalé');
        this.sheet = null;
    },
    async addPhoto(event) {
        const file = event.target.files[0];
        if (!file) return;
        try {
            const image = await compressPhoto(file);
            await this.push('photo', { ticket_id: this.current.id, image }, 'Photo ajoutée (' + Math.round((image.length - 23) * 0.75 / 1024) + ' Ko)');
        } catch (e) { this.flash('Photo impossible à compresser sous 500 Ko.', 'error'); }
        event.target.value = '';
    },

    initPad() {
        const c = this.$refs.pad;
        const ctx = c.getContext('2d');
        c.width = c.offsetWidth; c.height = 180;
        ctx.lineWidth = 2.2; ctx.lineCap = 'round'; ctx.strokeStyle = '#0C1E26';
        let drawing = false;
        const pos = (e) => { const r = c.getBoundingClientRect(); return [e.clientX - r.left, e.clientY - r.top]; };
        c.onpointerdown = (e) => { drawing = true; this.signing = true; c.setPointerCapture(e.pointerId); ctx.beginPath(); ctx.moveTo(...pos(e)); };
        c.onpointermove = (e) => { if (drawing) { ctx.lineTo(...pos(e)); ctx.stroke(); } };
        c.onpointerup = () => { drawing = false; };
    },
    clearPad() { const c = this.$refs.pad; c.getContext('2d').clearRect(0, 0, c.width, c.height); this.signing = false; },
    saveSignature() {
        if (!this.signing || !this.form.name) return this.flash('Nom du signataire et signature obligatoires.', 'error');
        this.push('sign', { ticket_id: this.current.id, name: this.form.name, signature: this.$refs.pad.toDataURL('image/png') }, 'Intervention signée');
        this.sheet = null;
    },

    // Documents de mes missions mis en cache sur l'appareil pour une consultation hors connexion.
    async prepareOffline() {
        if (!navigator.onLine || !('caches' in window)) return;
        const cache = await caches.open(DOC_CACHE);
        let n = 0;
        for (const m of this.data?.missions || []) for (const d of m.documents) {
            try { const res = await fetch(d.url, { credentials: 'same-origin' }); if (res.ok) { await cache.put(d.url, res); n++; } } catch (e) { /* suivant */ }
        }
        await this.store.set('docs-ready-' + userId, true);
        this.docsReady = true;
        this.flash(n + ' document(s) disponibles hors connexion');
    },

    async logout(form) {
        if (this.pending > 0 && !confirm('Des saisies ne sont pas encore envoyées. Elles seront perdues si vous vous déconnectez. Continuer ?')) return;
        await this.store.wipe();
        if ('caches' in window) await caches.delete(DOC_CACHE);
        form.submit();
    },

    fmtDate(iso) { if (!iso) return 'Non planifiée'; const d = new Date(iso); return d.toLocaleDateString('fr-FR', { weekday: 'short', day: '2-digit', month: '2-digit' }) + ' ' + d.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' }); },
    fmtDay(ymd) { return new Date(ymd + 'T00:00:00').toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' }); },
}));

Alpine.start();

if ('serviceWorker' in navigator && location.protocol === 'https:') {
    navigator.serviceWorker.register('/sw.js').catch(() => {});
}
