@extends('layouts.site', ['title' => __('Simulateur solaire : panneaux et batteries'), 'description' => __('Estimez en ligne votre installation solaire à Kinshasa : consommation, nombre de panneaux, batteries et onduleur. Résultat indicatif, validé par un ingénieur.')])

@section('content')
    @include('site.partials.page-hero', ['heading' => __('Simulateur solaire'), 'eyebrow' => __('Estimation gratuite'), 'intro' => __('Listez vos appareils et leurs heures d\'utilisation. Le simulateur estime la consommation, les panneaux, les batteries et l\'onduleur nécessaires.'), 'crumbs' => [[__('Simulateur solaire'), null]]])

    <form method="post" action="{{ lroute('simulator.quote') }}" class="wrap py-12" novalidate
          x-data="solarSimulator(@js(['params' => $params, 'presets' => $presets, 'locale' => app()->getLocale(), 'initial' => old('appliances', [])]))">
        @csrf
        @if ($errors->any())
            <div class="mb-8 rounded-md border border-danger/30 bg-danger/5 p-4 text-[15px] text-danger" role="alert">
                <ul class="list-disc pl-5">@foreach (array_slice($errors->all(), 0, 6) as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif

        <div class="grid gap-10 lg:grid-cols-12">
            <div class="lg:col-span-7">
                <div class="flex items-center justify-between gap-4">
                    <h2 class="flex items-center gap-3 text-xl font-bold"><span class="flex size-8 items-center justify-center rounded-full bg-deep font-display text-sm text-white">1</span>{{ __('Vos appareils') }}</h2>
                    <span class="text-sm text-steel" x-text="appliances.length + ' {{ __('appareil(s)') }}'"></span>
                </div>

                <div class="mt-5 space-y-3">
                    <template x-for="(a, i) in appliances" :key="i">
                        <div class="card grid grid-cols-2 gap-3 p-4 sm:grid-cols-12 sm:items-end">
                            <div class="col-span-2 sm:col-span-3">
                                <label class="text-[13px] font-semibold text-steel" :for="'n' + i">{{ __('Appareil') }}</label>
                                <input data-row-name :id="'n' + i" class="input mt-1" x-model="a.name" :name="'appliances[' + i + '][name]'" required maxlength="80">
                            </div>
                            <div class="sm:col-span-2">
                                <label class="text-[13px] font-semibold text-steel" :for="'w' + i">{{ __('Puissance (W)') }}</label>
                                <input :id="'w' + i" class="input mt-1" type="number" inputmode="numeric" min="1" x-model.number="a.watts" :name="'appliances[' + i + '][watts]'">
                            </div>
                            <div class="sm:col-span-1">
                                <label class="text-[13px] font-semibold text-steel" :for="'q' + i">{{ __('Qté') }}</label>
                                <input :id="'q' + i" class="input mt-1" type="number" inputmode="numeric" min="1" x-model.number="a.qty" :name="'appliances[' + i + '][qty]'">
                            </div>
                            <div class="sm:col-span-2">
                                <label class="text-[13px] font-semibold text-steel" :for="'d' + i" title="{{ __('Heures par jour, de 6 h à 18 h') }}">{{ __('h jour') }}</label>
                                <input :id="'d' + i" class="input mt-1 px-2" type="number" inputmode="decimal" min="0" max="12" step="0.5" x-model.number="a.hours_day" :name="'appliances[' + i + '][hours_day]'">
                            </div>
                            <div class="sm:col-span-2">
                                <label class="text-[13px] font-semibold text-steel" :for="'h' + i" title="{{ __('Heures par nuit, de 18 h à 6 h') }}">{{ __('h nuit') }}</label>
                                <input :id="'h' + i" class="input mt-1 px-2" type="number" inputmode="decimal" min="0" max="12" step="0.5" x-model.number="a.hours_night" :name="'appliances[' + i + '][hours_night]'">
                            </div>
                            <div class="col-span-2 flex items-center justify-between gap-2 sm:col-span-2 sm:justify-end">
                                <span class="text-sm font-semibold whitespace-nowrap text-deep" x-text="fmt(lineWh(a) / 1000, 2) + ' kWh/j'"></span>
                                <button type="button" class="inline-flex size-11 items-center justify-center rounded-md text-steel hover:bg-danger/10 hover:text-danger" @click="remove(i)" :aria-label="'{{ __('Retirer') }} ' + a.name"><x-lucide name="trash-2" class="size-5" /></button>
                            </div>
                        </div>
                    </template>
                </div>

                <div class="mt-5">
                    <p class="text-sm font-semibold text-steel">{{ __('Ajouter un appareil courant') }}</p>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <template x-for="pr in presets" :key="pr.key">
                            <button type="button" class="inline-flex min-h-10 items-center gap-1.5 rounded-full border border-line px-3.5 text-sm font-medium hover:border-deep hover:text-deep" @click="add(pr)"><x-lucide name="plus" class="size-4" /><span x-text="pr.name + ' · ' + pr.watts + ' W'"></span></button>
                        </template>
                        <button type="button" class="inline-flex min-h-10 items-center gap-1.5 rounded-full border border-deep px-3.5 text-sm font-semibold text-deep" @click="add(null)"><x-lucide name="plus" class="size-4" />{{ __('Autre appareil') }}</button>
                    </div>
                    <p class="mt-3 text-[13px] text-steel">{{ __('La puissance figure sur l\'étiquette de l\'appareil. Pour un réfrigérateur ou un climatiseur, comptez les heures où le compresseur tourne réellement (environ la moitié du temps).') }}</p>
                </div>

                <h2 class="mt-12 flex items-center gap-3 text-xl font-bold"><span class="flex size-8 items-center justify-center rounded-full bg-deep font-display text-sm text-white">2</span>{{ __('Vos choix') }}</h2>
                <div class="mt-5 grid gap-5 sm:grid-cols-2">
                    <div>
                        <label for="autonomy" class="field-label">{{ __('Autonomie sans soleil') }}</label>
                        <select id="autonomy" name="autonomy_days" x-model="autonomy_days" class="input">
                            <option value="0">{{ __('La nuit seulement') }}</option>
                            <option value="0.5">{{ __('Une demi-journée') }}</option>
                            <option value="1">{{ __('1 jour') }}</option>
                            <option value="2">{{ __('2 jours') }}</option>
                            <option value="3">{{ __('3 jours') }}</option>
                        </select>
                    </div>
                    <div>
                        <label for="battery" class="field-label">{{ __('Technologie de batterie') }}</label>
                        <select id="battery" name="battery_type" x-model="battery_type" class="input">
                            @foreach ($params['battery_types'] as $k => $b)<option value="{{ $k }}">{{ $b['label'] }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label for="voltage" class="field-label">{{ __('Tension du système') }}</label>
                        <select id="voltage" name="system_voltage" x-model="system_voltage" class="input"><option value="12">12 V</option><option value="24">24 V</option><option value="48">48 V</option></select>
                    </div>
                    <div>
                        <label for="panel" class="field-label">{{ __('Puissance d\'un panneau (Wc)') }}</label>
                        <input id="panel" name="panel_wp" type="number" min="100" max="800" step="5" x-model.number="panel_wp" class="input">
                    </div>
                </div>
            </div>

            {{-- Résultats --}}
            <div class="lg:col-span-5">
                <div class="on-dark sticky top-24 overflow-hidden rounded-2xl bg-navy text-white" aria-live="polite">
                    <div class="border-b border-white/10 p-6">
                        <p class="eyebrow">{{ __('Estimation') }}</p>
                        <p class="mt-3 text-sm text-[#A9B6BC]">{{ __('Consommation journalière') }}</p>
                        <p class="font-display text-4xl font-bold text-white"><span x-text="fmt(r.daily_kwh, 2)"></span> <span class="text-xl text-[#A9B6BC]">kWh/j</span></p>
                        <p class="mt-1 text-[13px] text-[#A9B6BC]"><span x-text="fmt(r.day_kwh, 2)"></span> kWh {{ __('le jour') }} · <span x-text="fmt(r.night_kwh, 2)"></span> kWh {{ __('la nuit') }}</p>
                    </div>
                    <dl class="grid grid-cols-2 divide-x divide-y divide-white/10">
                        <div class="p-5"><dt class="flex items-center gap-1.5 text-[13px] text-[#A9B6BC]"><x-lucide name="sun" class="size-4 text-lime" />{{ __('Puissance crête') }}</dt><dd class="mt-1 font-display text-2xl font-bold"><span x-text="fmt(r.installed_wp)"></span> <span class="text-sm text-[#A9B6BC]">Wc</span></dd><dd class="text-[13px] text-[#A9B6BC]"><span x-text="r.panels"></span> {{ __('panneaux de') }} <span x-text="panel_wp"></span> Wc</dd></div>
                        <div class="p-5"><dt class="flex items-center gap-1.5 text-[13px] text-[#A9B6BC]"><x-lucide name="battery-charging" class="size-4 text-lime" />{{ __('Batteries') }}</dt><dd class="mt-1 font-display text-2xl font-bold"><span x-text="fmt(r.battery_kwh, 1)"></span> <span class="text-sm text-[#A9B6BC]">kWh</span></dd><dd class="text-[13px] text-[#A9B6BC]"><span x-text="fmt(r.battery_ah)"></span> Ah {{ __('sous') }} <span x-text="system_voltage"></span> V</dd></div>
                        <div class="p-5"><dt class="flex items-center gap-1.5 text-[13px] text-[#A9B6BC]"><x-lucide name="plug-zap" class="size-4 text-lime" />{{ __('Onduleur') }}</dt><dd class="mt-1 font-display text-2xl font-bold"><span x-text="fmt(r.inverter_kva, 1)"></span> <span class="text-sm text-[#A9B6BC]">kVA</span></dd><dd class="text-[13px] text-[#A9B6BC]">{{ __('pointe') }} <span x-text="fmt(r.peak_w)"></span> W</dd></div>
                        <div class="p-5"><dt class="flex items-center gap-1.5 text-[13px] text-[#A9B6BC]"><x-lucide name="gauge" class="size-4 text-lime" />{{ __('Puissance branchée') }}</dt><dd class="mt-1 font-display text-2xl font-bold"><span x-text="fmt(r.connected_w)"></span> <span class="text-sm text-[#A9B6BC]">W</span></dd></div>
                    </dl>
                    <template x-if="r.budget">
                        <div class="border-t border-white/10 p-5"><p class="text-[13px] text-[#A9B6BC]">{{ __('Budget indicatif (matériel et pose)') }}</p><p class="mt-1 font-display text-xl font-bold"><span x-text="fmt(r.budget.min)"></span> – <span x-text="fmt(r.budget.max)"></span> USD</p>@if ($demoPrices)<p class="mt-2 text-[13px] font-semibold text-signal">{{ __('Prix de démonstration, fictifs : ce budget n\'est pas une offre.') }}</p>@endif</div>
                    </template>

                    <div class="border-t border-white/10 p-5">
                        <p class="text-[13px] font-semibold text-white">{{ __('Comparaison des batteries') }}</p>
                        <table class="mt-2 w-full text-left text-[13px]">
                            <thead class="text-[#A9B6BC]"><tr><th class="py-1 font-medium">{{ __('Technologie') }}</th><th class="py-1 text-right font-medium">kWh</th><th class="py-1 text-right font-medium">Ah</th></tr></thead>
                            <tbody>
                                <template x-for="c in compare" :key="c.key">
                                    <tr :class="c.key === battery_type && 'text-lime'"><td class="py-1" x-text="c.label"></td><td class="py-1 text-right" x-text="fmt(c.r.battery_kwh, 1)"></td><td class="py-1 text-right" x-text="fmt(c.r.battery_ah)"></td></tr>
                                </template>
                            </tbody>
                        </table>
                    </div>

                    <div class="bg-white/[.04] p-5 text-[13px] leading-relaxed text-[#A9B6BC]">
                        <p class="flex gap-2"><x-lucide name="info" class="mt-0.5 size-4 shrink-0 text-signal" /><span>{{ __('Estimation indicative, à valider par un ingénieur ELECINFO après visite technique avant toute installation.') }}</span></p>
                        <p class="mt-2">{{ __('Hypothèses : :psh h d\'ensoleillement équivalent par jour à Kinshasa, :loss % de pertes, simultanéité :sim %, marge de démarrage ×:surge.', ['psh' => num($params['peak_sun_hours'], 1), 'loss' => (int) round($params['losses'] * 100), 'sim' => (int) round($params['simultaneity'] * 100), 'surge' => num($params['surge_factor'], 2)]) }}</p>
                    </div>
                    <div class="p-5">
                        <button type="button" class="btn-solar w-full" @click="showSend = true; $nextTick(() => document.getElementById('sim-send').scrollIntoView({ behavior: 'smooth' }))" :disabled="r.daily_kwh <= 0">{{ __('Recevoir un devis pour cette configuration') }}</button>
                    </div>
                </div>
            </div>
        </div>

        <section id="sim-send" x-show="showSend || {{ $errors->any() ? 'true' : 'false' }}" x-cloak class="mt-14 rounded-2xl border border-line p-6 sm:p-10">
            <h2 class="flex items-center gap-3 text-xl font-bold"><span class="flex size-8 items-center justify-center rounded-full bg-deep font-display text-sm text-white">3</span>{{ __('Transmettre la simulation à un ingénieur') }}</h2>
            <p class="mt-2 text-[15px] text-steel">{{ __('Nous recevons votre liste d\'appareils et le résultat. Un ingénieur vous rappelle pour vérifier les hypothèses et organiser la visite.') }}</p>
            <div class="mt-6 grid gap-5 sm:grid-cols-2">
                <div><label for="s-name" class="field-label">{{ __('Nom et prénom') }} <span class="text-danger">*</span></label><input id="s-name" name="name" value="{{ old('name', auth()->user()?->name) }}" required autocomplete="name" class="input">@error('name')<p class="field-error">{{ $message }}</p>@enderror</div>
                <div><label for="s-phone" class="field-label">{{ __('Téléphone') }} <span class="text-danger">*</span></label><input id="s-phone" name="phone" type="tel" value="{{ old('phone', auth()->user()?->phone) }}" required autocomplete="tel" class="input" placeholder="+243 8XX XXX XXX">@error('phone')<p class="field-error">{{ $message }}</p>@enderror</div>
                <div><label for="s-email" class="field-label">{{ __('E-mail') }}</label><input id="s-email" name="email" type="email" value="{{ old('email', auth()->user()?->email) }}" autocomplete="email" class="input">@error('email')<p class="field-error">{{ $message }}</p>@enderror</div>
                <div><label for="s-company" class="field-label">{{ __('Entreprise') }}</label><input id="s-company" name="company" value="{{ old('company') }}" class="input"></div>
                <div><label for="s-building" class="field-label">{{ __('Type de bâtiment') }}</label><select id="s-building" name="building_type" class="input"><option value="">{{ __('Choisir…') }}</option>@foreach (\App\Support\QuoteForm::buildingTypes() as $v => $l)<option value="{{ $v }}" @selected(old('building_type') === $v)>{{ $l }}</option>@endforeach</select></div>
                <div><label for="s-commune" class="field-label">{{ __('Commune') }}</label><select id="s-commune" name="commune" class="input"><option value="">{{ __('Choisir…') }}</option>@foreach (\App\Support\QuoteForm::COMMUNES as $c)<option @selected(old('commune') === $c)>{{ $c }}</option>@endforeach<option value="Autre">{{ __('Autre / hors Kinshasa') }}</option></select></div>
                <div class="sm:col-span-2"><label for="s-notes" class="field-label">{{ __('Précisions') }}</label><textarea id="s-notes" name="notes" rows="3" class="input" placeholder="{{ __('Groupe électrogène existant, contraintes de toiture, appareils à garder pendant les coupures…') }}">{{ old('notes') }}</textarea></div>
            </div>
            <label class="mt-5 flex items-start gap-3 text-[15px]"><input type="checkbox" name="privacy" value="1" required class="mt-1 size-4 accent-deep"><span>{!! __('J\'accepte que mes données soient utilisées pour traiter ma demande, conformément à la :link.', ['link' => '<a href="'.lroute('privacy').'" target="_blank">'.e(__('politique de confidentialité')).'</a>']) !!}</span></label>
            @error('privacy')<p class="field-error">{{ $message }}</p>@enderror
            <input type="text" name="website" tabindex="-1" autocomplete="off" class="hidden" aria-hidden="true">
            <button type="submit" class="btn-primary mt-6">{{ __('Envoyer ma simulation') }} <x-lucide name="send" class="size-4" /></button>
        </section>
    </form>
@endsection
