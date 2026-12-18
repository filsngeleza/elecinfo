import Alpine from 'alpinejs';
import collapse from '@alpinejs/collapse';
import { solarSimulator } from './solar';
import { consent } from './consent';
import { installApp } from './install';

window.Alpine = Alpine;
Alpine.plugin(collapse);
Alpine.data('solarSimulator', solarSimulator);
Alpine.data('consent', consent);
Alpine.data('installApp', installApp);

// Formulaires : empêche le double envoi et affiche l'état de chargement.
document.addEventListener('submit', (e) => {
    const form = e.target;
    if (!(form instanceof HTMLFormElement) || form.dataset.noLock !== undefined) return;
    const btn = form.querySelector('button[type="submit"]');
    if (btn) {
        btn.disabled = true;
        btn.setAttribute('aria-busy', 'true');
    }
});

Alpine.start();

// Progressive Web App : page hors ligne de secours (ENF-PWA-01).
if ('serviceWorker' in navigator && location.protocol === 'https:') {
    window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));
}
