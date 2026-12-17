@extends('layouts.site', ['title' => __('Messagerie ELECINFO'), 'description' => __("Accès à la messagerie @elecinfo.pro de l'équipe ELECINFO et signature e-mail aux couleurs de l'entreprise."), 'noindex' => true])

@php
    $c = company();
    $locale = app()->getLocale();
    $sig = [
        'logo' => rtrim(config('app.url'), '/').'/brand/elecinfo_logo-email.png',
        'site' => rtrim($c['website'], '/'),
        'siteLabel' => preg_replace('#^https?://#', '', rtrim($c['website'], '/')),
        'phones' => $c['phones'],
        'address' => $c['address'].', '.$c['city'].', '.__('RD Congo'),
        'tagline' => $c['tagline'][$locale] ?? $c['tagline']['fr'],
        'domains' => __('Électricité · Énergie solaire · Informatique · Électronique · Automatisation'),
        'placeholderName' => __('Prénom Nom'),
        'email' => $c['email'],
    ];
@endphp

@section('content')
    @include('site.partials.page-hero', ['heading' => __('Messagerie ELECINFO'), 'intro' => __("Lire ses e-mails @elecinfo.pro et signer chaque message aux couleurs d'ELECINFO."), 'crumbs' => [[__('Messagerie'), null]]])

    <section class="wrap grid gap-8 py-14 lg:grid-cols-12">
        <div class="flex flex-col gap-8 lg:col-span-5">
            <div class="card p-6">
                <x-lucide name="mail" class="size-8 text-energy" />
                <h2 class="mt-4 text-xl font-bold">{{ __('Ouvrir la messagerie') }}</h2>
                <p class="mt-2 text-[15px] text-steel">{{ __('Connectez-vous avec votre adresse complète (par exemple :email) et votre mot de passe. La messagerie est hébergée chez OVHcloud.', ['email' => $c['email']]) }}</p>
                <a href="https://mail.ovh.net/" class="btn-primary mt-5 w-full" rel="noopener" target="_blank">{{ __('Ouvrir le webmail') }}</a>
                <p class="mt-3 text-[13px] text-steel">{{ __("Mot de passe oublié ou nouvelle boîte : demandez à l'administrateur, qui gère les comptes dans l'espace client OVHcloud.") }}</p>
            </div>

            <div class="card p-6">
                <x-lucide name="monitor-smartphone" class="size-8 text-energy" />
                <h2 class="mt-4 text-xl font-bold">{{ __('Sur téléphone ou dans Outlook') }}</h2>
                <p class="mt-2 text-[15px] text-steel">{{ __('Ajoutez un compte de type IMAP avec ces réglages :') }}</p>
                <dl class="mt-4 grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-2 text-[15px]">
                    <dt class="font-semibold">{{ __('Identifiant') }}</dt><dd>{{ __('votre adresse complète') }}</dd>
                    <dt class="font-semibold">{{ __('Serveur entrant') }}</dt><dd><code>ssl0.ovh.net</code> · IMAP · {{ __('port') }} 993 · SSL</dd>
                    <dt class="font-semibold">{{ __('Serveur sortant') }}</dt><dd><code>ssl0.ovh.net</code> · SMTP · {{ __('port') }} 465 · SSL</dd>
                </dl>
            </div>
        </div>

        <div class="card p-6 lg:col-span-7" x-data="mailSignature(@js($sig))">
            <x-lucide name="mail" class="size-8 text-energy" />
            <h2 class="mt-4 text-xl font-bold">{{ __('Votre signature e-mail') }}</h2>
            <p class="mt-2 text-[15px] text-steel">{{ __('Remplissez vos informations, copiez la signature, puis collez-la dans les réglages de signature de votre messagerie.') }}</p>

            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                <div><label class="field-label" for="sig-name">{{ __('Prénom et nom') }}</label><input id="sig-name" class="input" x-model="name" autocomplete="name"></div>
                <div><label class="field-label" for="sig-role">{{ __('Fonction') }}</label><input id="sig-role" class="input" x-model="role" autocomplete="organization-title"></div>
                <div><label class="field-label" for="sig-phone">{{ __('Téléphone direct (facultatif)') }}</label><input id="sig-phone" class="input" x-model="phone" inputmode="tel" autocomplete="tel"></div>
                <div><label class="field-label" for="sig-email">{{ __('Adresse e-mail') }}</label><input id="sig-email" class="input" x-model="email" inputmode="email" autocomplete="email"></div>
            </div>

            <h3 class="mt-6 text-[15px] font-semibold">{{ __('Aperçu') }}</h3>
            <div class="mt-2 overflow-x-auto rounded-md border border-dashed border-line bg-white p-4" x-ref="preview" x-html="html()"></div>

            <div class="mt-5 flex flex-wrap gap-3">
                <button type="button" class="btn-primary" @click="copy()">{{ __('Copier la signature') }}</button>
                <button type="button" class="btn-secondary" @click="copyCode()">{{ __('Copier le code HTML') }}</button>
            </div>
            <p class="mt-3 min-h-6 text-[15px] font-semibold text-energy" role="status" x-text="message"></p>

            <h3 class="mt-4 text-[15px] font-semibold">{{ __('Où la coller') }}</h3>
            <ul class="mt-2 list-disc space-y-1 pl-5 text-[15px] text-steel">
                <li>{{ __('Webmail OVHcloud : Paramètres, puis Identités ou Signature.') }}</li>
                <li>{{ __('Outlook : Fichier, Options, Courrier, puis Signatures.') }}</li>
                <li>{{ __('Téléphone : ouvrez cette page sur le téléphone, copiez, puis collez dans les réglages de signature.') }}</li>
            </ul>
        </div>
    </section>

    <script>
        function mailSignature(s) {
            const esc = v => String(v).replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
            const link = 'color:#0B5E33;text-decoration:none';
            return {
                name: '', role: '', phone: '', email: s.email, message: '',
                html() {
                    const phones = [this.phone.trim()].concat(s.phones).filter((v, i, a) => v && a.indexOf(v) === i)
                        .map(n => '<a href="tel:' + esc(n.replace(/[^+\d]/g, '')) + '" style="color:#16211B;text-decoration:none">' + esc(n) + '</a>');
                    const mail = this.email.trim() || s.email;
                    return '<table cellpadding="0" cellspacing="0" border="0" style="font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:1.45;color:#16211B;border-collapse:collapse">'
                        + '<tr><td style="padding:0 0 8px 0"><a href="' + esc(s.site) + '"><img src="' + esc(s.logo) + '" width="180" height="47" alt="ELECINFO" style="display:block;border:0;width:180px;height:47px"></a></td></tr>'
                        + '<tr><td style="border-top:3px solid #1A8C44;padding:8px 0 0 0">'
                        + '<div style="font-size:15px;font-weight:bold;color:#0B5E33">' + esc(this.name.trim() || s.placeholderName) + '</div>'
                        + (this.role.trim() ? '<div style="color:#5E6B73">' + esc(this.role.trim()) + '</div>' : '')
                        + '<div style="padding-top:6px">' + phones.join(' &nbsp;|&nbsp; ') + '</div>'
                        + '<div><a href="mailto:' + esc(mail) + '" style="' + link + '">' + esc(mail) + '</a> &nbsp;|&nbsp; <a href="' + esc(s.site) + '" style="' + link + '">' + esc(s.siteLabel) + '</a></div>'
                        + '<div style="color:#5E6B73">' + esc(s.address) + '</div>'
                        + '<div style="padding-top:6px;color:#1A8C44;font-weight:bold">' + esc(s.tagline) + '</div>'
                        + '<div style="font-size:11px;color:#5E6B73">' + esc(s.domains) + '</div>'
                        + '</td></tr></table>';
                },
                async copy() {
                    try {
                        await navigator.clipboard.write([new ClipboardItem({
                            'text/html': new Blob([this.html()], {type: 'text/html'}),
                            'text/plain': new Blob([this.$refs.preview.innerText], {type: 'text/plain'}),
                        })]);
                        this.message = @js(__('Signature copiée. Collez-la dans votre messagerie.'));
                    } catch (e) {
                        const r = document.createRange(); r.selectNodeContents(this.$refs.preview);
                        const sel = getSelection(); sel.removeAllRanges(); sel.addRange(r);
                        this.message = document.execCommand('copy') ? @js(__('Signature copiée. Collez-la dans votre messagerie.')) : @js(__('La signature est sélectionnée : faites Ctrl+C.'));
                    }
                },
                async copyCode() {
                    try { await navigator.clipboard.writeText(this.html()); this.message = @js(__('Code HTML copié.')); }
                    catch (e) { this.message = @js(__('Copie impossible dans ce navigateur.')); }
                },
            };
        }
    </script>
@endsection
