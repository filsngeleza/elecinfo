// Installation du site comme application (PWA) : invitation discrète, un clic pour installer.
// - Chrome, Edge, Samsung Internet, Opera (Android, Windows, macOS, Linux, ChromeOS) : fenêtre d'installation du navigateur.
// - iPhone et iPad : pas d'installation automatique possible (Apple), on montre les deux gestes à faire.
// - Safari sur Mac : « Fichier > Ajouter au Dock ».
// Rien n'est affiché si le site est déjà ouvert comme application, ni pendant 30 jours après « Plus tard ».
const KEY = 'elecinfo-install-later';
const LATER_DAYS = 30;
const DELAY_MS = 6000;

let deferred = null;
window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault();
    deferred = e;
    window.dispatchEvent(new CustomEvent('elecinfo-installable'));
});

export function isStandalone() {
    return window.matchMedia('(display-mode: standalone)').matches
        || window.matchMedia('(display-mode: window-controls-overlay)').matches
        || window.navigator.standalone === true;
}

export function platform(ua = navigator.userAgent, touch = navigator.maxTouchPoints || 0) {
    const ios = /iPhone|iPad|iPod/i.test(ua) || (/Macintosh/.test(ua) && touch > 1);
    if (ios) return 'ios';
    const safari = /Safari/.test(ua) && !/Chrome|Chromium|CriOS|Edg|OPR|Firefox|FxiOS|SamsungBrowser|Android/.test(ua);
    if (safari && /Macintosh/.test(ua)) return 'mac-safari';
    return 'other';
}

function laterActive() {
    try {
        const t = Number(localStorage.getItem(KEY));
        return t > 0 && Date.now() - t < LATER_DAYS * 86400000;
    } catch (e) {
        return false;
    }
}

export function installApp() {
    return {
        open: false,      // bandeau visible
        help: false,      // instructions iPhone / Mac affichées
        can: false,       // installation possible sur cet appareil
        mode: 'prompt',   // prompt | ios | mac-safari
        init() {
            this.$watch('can', (v) => window.dispatchEvent(new CustomEvent('elecinfo-install-state', { detail: v })));
            if (isStandalone()) return;
            const p = platform();
            if (p !== 'other') { this.mode = p; this.can = true; }
            if (deferred) this.can = true;
            window.addEventListener('elecinfo-installable', () => { this.mode = 'prompt'; this.can = true; });
            window.addEventListener('appinstalled', () => { this.can = false; this.open = false; deferred = null; });
            setTimeout(() => this.maybeShow(), DELAY_MS);
        },
        // Pas par-dessus une autre fenêtre (pop-up, consentement, WhatsApp ouvert).
        busy() {
            return document.body.dataset.popupOpen === '1'
                || !!document.querySelector('[data-consent]:not([style*="display: none"])')
                || document.documentElement.style.overflow === 'hidden';
        },
        maybeShow(tries = 0) {
            if (!this.can || laterActive()) return;
            if (this.busy()) { if (tries < 20) setTimeout(() => this.maybeShow(tries + 1), 3000); return; }
            this.open = true;
        },
        // Lien « Installer l'application » du pied de page : ignore « Plus tard ».
        show() {
            if (!this.can) return;
            this.open = true;
            if (this.mode !== 'prompt') this.help = true;
        },
        async install() {
            if (this.mode !== 'prompt') { this.help = true; return; }
            if (!deferred) return;
            const ev = deferred;
            deferred = null;
            ev.prompt();
            const choice = await ev.userChoice.catch(() => null);
            this.open = false;
            if (choice?.outcome === 'accepted') this.can = false;
            else this.later();
        },
        later() {
            this.open = false;
            this.help = false;
            try { localStorage.setItem(KEY, String(Date.now())); } catch (e) {}
        },
    };
}
