// Consentement à la mesure d'audience : rien n'est chargé avant un choix explicite.
const KEY = 'elecinfo-consent-v1';

function loadAnalytics(cfg) {
    if (cfg.plausible) {
        const s = document.createElement('script');
        s.defer = true;
        s.dataset.domain = cfg.plausible;
        s.src = 'https://plausible.io/js/script.js';
        document.head.appendChild(s);
    }
    if (cfg.ga4) {
        const s = document.createElement('script');
        s.async = true;
        s.src = `https://www.googletagmanager.com/gtag/js?id=${encodeURIComponent(cfg.ga4)}`;
        document.head.appendChild(s);
        window.dataLayer = window.dataLayer || [];
        window.gtag = function () { window.dataLayer.push(arguments); };
        window.gtag('js', new Date());
        window.gtag('config', cfg.ga4, { anonymize_ip: true });
    }
}

export function consent() {
    return {
        pending: false,
        init() {
            const v = localStorage.getItem(KEY);
            if (v === 'yes') loadAnalytics(window.ELECINFO_ANALYTICS || {});
            this.pending = v === null;
        },
        decide(ok) {
            localStorage.setItem(KEY, ok ? 'yes' : 'no');
            this.pending = false;
            if (ok) loadAnalytics(window.ELECINFO_ANALYTICS || {});
        },
    };
}
