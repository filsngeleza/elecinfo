<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#0B5E33">
    <title>Portail technicien · ELECINFO</title>
    <link rel="icon" href="/icons/favicon.svg" type="image/svg+xml">
    <link rel="manifest" href="/manifest.webmanifest">
    @vite(['resources/css/app.css', 'resources/js/tech.js'])
</head>
<body class="bg-mist text-navy antialiased">
<div x-data="techApp({{ $user->id }})" x-cloak class="mx-auto min-h-screen max-w-xl pb-24">
    <header class="sticky top-0 z-20 bg-deep text-white shadow">
        <div class="flex items-center justify-between gap-3 px-4 py-3">
            <button type="button" class="flex items-center gap-2 font-display font-bold" x-on:click="view = 'missions'; current = null">
                <img src="/brand/elecinfo_symbole_fond-sombre.svg" alt="" class="size-7"> Terrain
            </button>
            <div class="flex items-center gap-2 text-[13px]">
                <span class="rounded-full px-2 py-0.5" :class="online ? 'bg-white/15' : 'bg-signal text-navy'" x-text="online ? 'En ligne' : 'Hors ligne'"></span>
                <button type="button" class="rounded-full bg-white/15 px-2 py-0.5" x-show="pending > 0" x-on:click="sync()" x-text="pending + ' à envoyer'"></button>
            </div>
        </div>
        <nav class="flex border-t border-white/10 text-[14px]" x-show="view !== 'mission'">
            <button type="button" class="flex-1 py-2" :class="view === 'missions' && 'bg-white/10 font-semibold'" x-on:click="view = 'missions'">Missions</button>
            <button type="button" class="flex-1 py-2" :class="view === 'planning' && 'bg-white/10 font-semibold'" x-on:click="view = 'planning'">Planning</button>
            <button type="button" class="flex-1 py-2" :class="view === 'more' && 'bg-white/10 font-semibold'" x-on:click="view = 'more'">Plus</button>
        </nav>
    </header>

    <div class="fixed inset-x-0 bottom-4 z-50 mx-auto flex max-w-xl flex-col gap-2 px-4" aria-live="polite">
        <template x-for="m in messages" :key="m.id">
            <p class="rounded-lg px-4 py-2 text-[14px] shadow" :class="{ 'bg-energy text-white': m.kind === 'ok', 'bg-signal text-navy': m.kind === 'warn', 'bg-[#B42318] text-white': m.kind === 'error' }" x-text="m.text"></p>
        </template>
    </div>

    <main class="px-4 pt-4">
        <p x-show="!data" class="py-16 text-center text-steel">Chargement des missions…</p>

        {{-- Missions du jour et à venir --}}
        <section x-show="data && view === 'missions'">
            <template x-for="group in [['today', 'Aujourd\'hui et en cours'], ['next', 'À venir']]" :key="group[0]">
                <div class="mb-6">
                    <h2 class="mb-2 font-display text-lg font-bold" x-text="group[1]"></h2>
                    <p class="text-[14px] text-steel" x-show="missionsOf(group[0]).length === 0">Aucune mission.</p>
                    <template x-for="m in missionsOf(group[0])" :key="m.id">
                        <button type="button" class="mb-2 block w-full rounded-xl bg-white p-4 text-left shadow-sm" x-on:click="open(m)">
                            <span class="flex items-center justify-between text-[13px] text-steel">
                                <span x-text="m.reference + (m.project ? ' · ' + m.project : '')"></span>
                                <span class="rounded-full bg-mist px-2 py-0.5 font-semibold text-deep" x-text="statusLabels[m.status] || m.status"></span>
                            </span>
                            <span class="mt-1 block font-semibold" x-text="m.title"></span>
                            <span class="mt-1 block text-[14px] text-steel" x-text="fmtDate(m.scheduled_at) + ' · ' + (m.site.commune || m.site.address || '')"></span>
                            <span class="mt-1 inline-block rounded bg-[#B42318] px-1.5 text-[12px] font-semibold text-white" x-show="m.priority === 'urgent'">Urgent</span>
                        </button>
                    </template>
                </div>
            </template>
        </section>

        {{-- Planning personnel --}}
        <section x-show="data && view === 'planning'">
            <h2 class="mb-3 font-display text-lg font-bold">Mon planning</h2>
            <p class="text-[14px] text-steel" x-show="planning().length === 0">Rien de planifié.</p>
            <template x-for="(it, i) in planning()" :key="i">
                <div>
                    <p class="mt-4 text-[13px] font-semibold uppercase text-steel" x-show="i === 0 || planning()[i - 1].date !== it.date" x-text="fmtDay(it.date)"></p>
                    <div class="mt-1 rounded-lg bg-white px-3 py-2 shadow-sm">
                        <p class="text-[14px]"><strong x-text="it.time"></strong> <span x-text="it.label"></span></p>
                        <p class="text-[12px] text-steel" x-text="it.kind"></p>
                    </div>
                </div>
            </template>
        </section>

        {{-- Plus : hors ligne, incident, déconnexion --}}
        <section x-show="data && view === 'more'" class="flex flex-col gap-3">
            <div class="rounded-xl bg-white p-4 shadow-sm">
                <h2 class="font-semibold">Hors connexion</h2>
                <p class="mt-1 text-[14px] text-steel">Les missions sont conservées chiffrées sur l'appareil. Les saisies faites sans réseau partent automatiquement au retour de la connexion.</p>
                <button type="button" class="btn-primary mt-3 w-full" x-on:click="prepareOffline()" :disabled="!online">Télécharger les documents de mes missions</button>
                <p class="mt-2 text-[13px] text-energy" x-show="docsReady">Documents déjà préparés pour une consultation hors connexion.</p>
            </div>
            <button type="button" class="rounded-xl bg-white p-4 text-left font-semibold text-[#B42318] shadow-sm" x-on:click="current = null; sheetOpen('incident')">Signaler un incident</button>
            <form method="post" action="{{ route('fr.logout') }}" x-ref="logoutForm">
                @csrf
                <button type="button" class="w-full rounded-xl bg-white p-4 text-left shadow-sm" x-on:click="logout($refs.logoutForm)">Se déconnecter ({{ $user->name }})</button>
            </form>
        </section>

        {{-- Fiche mission --}}
        <section x-show="view === 'mission' && current">
            <template x-if="current">
                <div>
                    <button type="button" class="mb-3 text-[14px] text-deep" x-on:click="view = 'missions'">← Mes missions</button>
                    <div class="rounded-xl bg-white p-4 shadow-sm">
                        <p class="text-[13px] text-steel" x-text="current.reference + ' · ' + (statusLabels[current.status] || current.status)"></p>
                        <h1 class="mt-1 font-display text-xl font-bold" x-text="current.title"></h1>
                        <p class="mt-2 whitespace-pre-line text-[15px]" x-text="current.description"></p>
                        <p class="mt-2 text-[14px] text-steel" x-show="current.equipment" x-text="'Équipement : ' + current.equipment"></p>
                        <p class="mt-2 rounded bg-signal/20 px-3 py-2 text-[14px] font-semibold" x-show="current.signed" x-text="'Signée par ' + current.signed_by + ' : plus de modification possible.'"></p>
                    </div>

                    <div class="mt-3 rounded-xl bg-white p-4 shadow-sm">
                        <h2 class="font-semibold">Client et site</h2>
                        <p class="mt-1" x-text="current.client.name"></p>
                        <a class="text-deep" :href="'tel:' + current.client.phone" x-show="current.client.phone" x-text="current.client.phone"></a>
                        <p class="mt-2 text-[14px]" x-text="[current.site.name, current.site.address, current.site.commune].filter(Boolean).join(', ')"></p>
                        <p class="mt-1 text-[14px] text-steel" x-show="current.site.access_notes" x-text="'Accès : ' + current.site.access_notes"></p>
                        <a class="mt-1 inline-block text-[14px] text-deep" x-show="current.site.lat" :href="'https://www.openstreetmap.org/?mlat=' + current.site.lat + '&mlon=' + current.site.lng + '#map=18/' + current.site.lat + '/' + current.site.lng" target="_blank" rel="noopener">Voir sur la carte</a>
                        <details class="mt-3 text-[14px]" x-show="current.history.length">
                            <summary class="cursor-pointer text-steel">Historique chez ce client</summary>
                            <template x-for="h in current.history" :key="h.reference"><p class="mt-1" x-text="h.date.split('-').reverse().join('/') + ' · ' + h.reference + ' · ' + h.title + ' (' + h.status + ')'"></p></template>
                        </details>
                    </div>

                    <div class="mt-3 rounded-xl bg-white p-4 shadow-sm" x-show="current.documents.length">
                        <h2 class="font-semibold">Documents techniques</h2>
                        <template x-for="d in current.documents" :key="d.id"><a class="mt-1 block text-[14px] text-deep" :href="d.url" target="_blank" x-text="d.title + ' · ' + d.category"></a></template>
                    </div>

                    <div class="mt-3 grid grid-cols-2 gap-2" x-show="!current.signed">
                        <template x-for="s in current.allowed" :key="s">
                            <button type="button" class="btn-primary" x-on:click="form = {}; setStatus(s)" x-text="'→ ' + (statusLabels[s] || s)"></button>
                        </template>
                        <button type="button" class="btn rounded-lg bg-white shadow-sm" x-show="!(data.running && data.running.ticket_id === current.id)" :disabled="!!data.running" x-on:click="clock('clock_in')">Début de mission</button>
                        <button type="button" class="btn rounded-lg bg-signal text-navy" x-show="data.running && data.running.ticket_id === current.id" x-on:click="clock('clock_out')">Fin de mission</button>
                        <button type="button" class="btn rounded-lg bg-white shadow-sm" x-on:click="sheetOpen('note')">Note</button>
                        <button type="button" class="btn rounded-lg bg-white shadow-sm" x-on:click="sheetOpen('material')">Matériel utilisé</button>
                        <label class="btn cursor-pointer rounded-lg bg-white text-center shadow-sm">Photo<input type="file" accept="image/*" capture="environment" class="sr-only" x-on:change="addPhoto($event)"></label>
                        <button type="button" class="btn rounded-lg bg-white shadow-sm" x-on:click="sheetOpen('report'); form.report = current.report || ''">Rapport</button>
                        <button type="button" class="btn rounded-lg bg-white text-[#B42318] shadow-sm" x-on:click="sheetOpen('incident')">Incident</button>
                        <button type="button" class="btn-primary col-span-2" x-on:click="sheetOpen('sign')">Signature du client et clôture</button>
                    </div>

                    <div class="mt-3 rounded-xl bg-white p-4 text-[14px] shadow-sm">
                        <p>Temps pointé : <strong x-text="Math.floor(current.minutes / 60) + ' h ' + String(current.minutes % 60).padStart(2, '0')"></strong> · Photos : <strong x-text="current.photos"></strong></p>
                        <template x-for="(m, i) in current.materials" :key="i"><p class="mt-1" x-text="m.quantity + ' ' + m.unit + ' · ' + m.description + ' (' + ({declared: 'déclaré', validated: 'validé', rejected: 'refusé'}[m.status]) + ')'"></p></template>
                        <a class="mt-2 inline-block text-deep" :href="current.report_url" target="_blank">Rapport d'intervention (PDF)</a>
                    </div>
                </div>
            </template>
        </section>
    </main>

    {{-- Feuilles de saisie --}}
    <div class="fixed inset-0 z-40 flex items-end bg-black/40" x-show="sheet" x-transition.opacity x-on:keydown.escape.window="sheet = null">
        <div class="mx-auto w-full max-w-xl rounded-t-2xl bg-white p-5" x-on:click.outside="if (sheet !== 'sign') sheet = null">
            <template x-if="sheet === 'note'">
                <form x-on:submit.prevent="saveNote()" data-no-lock>
                    <label class="font-semibold" for="t-note">Note interne</label>
                    <textarea id="t-note" class="mt-2 w-full rounded-lg border-line" rows="4" x-model="form.note" required></textarea>
                    <button class="btn-primary mt-3 w-full">Enregistrer</button>
                </form>
            </template>
            <template x-if="sheet === 'report'">
                <form x-on:submit.prevent="saveReport()" data-no-lock>
                    <label class="font-semibold" for="t-report">Rapport d'intervention : constat, travaux, essais, recommandations</label>
                    <textarea id="t-report" class="mt-2 w-full rounded-lg border-line" rows="8" x-model="form.report" required></textarea>
                    <button class="btn-primary mt-3 w-full">Enregistrer le rapport</button>
                </form>
            </template>
            <template x-if="sheet === 'material'">
                <form x-on:submit.prevent="saveMaterial()" data-no-lock>
                    <p class="font-semibold">Matériel utilisé</p>
                    <label class="mt-2 block text-[14px]" for="t-item">Article de la grille</label>
                    <select id="t-item" class="w-full rounded-lg border-line" x-model="form.price_item_id">
                        <option value="">Autre (saisie libre)</option>
                        <template x-for="p in data.price_items" :key="p.id"><option :value="p.id" x-text="p.code + ' · ' + p.name"></option></template>
                    </select>
                    <label class="mt-2 block text-[14px]" for="t-desc" x-show="!form.price_item_id">Désignation</label>
                    <input id="t-desc" class="w-full rounded-lg border-line" x-show="!form.price_item_id" x-model="form.description" :required="!form.price_item_id">
                    <div class="mt-2 flex gap-2">
                        <input class="w-2/3 rounded-lg border-line" type="number" step="0.01" min="0.01" placeholder="Quantité" x-model="form.quantity" required aria-label="Quantité">
                        <input class="w-1/3 rounded-lg border-line" placeholder="Unité" x-model="form.unit" aria-label="Unité">
                    </div>
                    <p class="mt-2 text-[13px] text-steel">Le matériel sort du stock après validation par un responsable.</p>
                    <button class="btn-primary mt-3 w-full">Déclarer</button>
                </form>
            </template>
            <template x-if="sheet === 'incident'">
                <form x-on:submit.prevent="saveIncident()" data-no-lock>
                    <p class="font-semibold">Signaler un incident</p>
                    <div class="mt-2 flex gap-2">
                        <label class="flex-1 rounded-lg border border-line p-2 text-center"><input type="radio" value="safety" x-model="form.type" required> Sécurité</label>
                        <label class="flex-1 rounded-lg border border-line p-2 text-center"><input type="radio" value="equipment" x-model="form.type"> Matériel</label>
                    </div>
                    <select class="mt-2 w-full rounded-lg border-line" x-model="form.severity" aria-label="Gravité">
                        <option value="medium">Gravité moyenne</option><option value="low">Gravité faible</option><option value="high">Grave</option>
                    </select>
                    <textarea class="mt-2 w-full rounded-lg border-line" rows="4" placeholder="Que s'est-il passé ?" x-model="form.description" required aria-label="Description"></textarea>
                    <p class="mt-1 text-[13px] text-steel">Un incident de sécurité prévient immédiatement le responsable technique.</p>
                    <button class="btn-primary mt-3 w-full">Envoyer</button>
                </form>
            </template>
            <template x-if="sheet === 'sign'">
                <div>
                    <p class="font-semibold">Validation par le client</p>
                    <p class="text-[13px] text-steel">Après signature, l'intervention passe à « Résolu » et vous ne pourrez plus la modifier.</p>
                    <input class="mt-2 w-full rounded-lg border-line" placeholder="Nom du signataire" x-model="form.name" aria-label="Nom du signataire">
                    <canvas x-ref="pad" class="mt-2 h-[180px] w-full touch-none rounded-lg border border-line bg-mist" aria-label="Zone de signature"></canvas>
                    <div class="mt-3 flex gap-2">
                        <button type="button" class="btn flex-1 rounded-lg bg-mist" x-on:click="clearPad()">Effacer</button>
                        <button type="button" class="btn flex-1 rounded-lg bg-mist" x-on:click="sheet = null">Annuler</button>
                        <button type="button" class="btn-primary flex-1" x-on:click="saveSignature()">Valider</button>
                    </div>
                </div>
            </template>
        </div>
    </div>
</div>
</body>
</html>
