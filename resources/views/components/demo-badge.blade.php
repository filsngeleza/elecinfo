@props(['long' => false])
@if ($long)
    <p {{ $attributes->merge(['class' => 'flex items-start gap-2 rounded-lg border border-signal/40 bg-signal/10 px-4 py-3 text-[14px] text-navy']) }} role="note">
        <x-lucide name="flask-conical" class="mt-0.5 size-4 shrink-0 text-signal" />
        <span><strong>{{ __('Exemple fictif (démo)') }}</strong> · {{ __('Contenu de démonstration, sans lien avec un client ou un chantier réel. Il sera remplacé par les informations réelles d\'ELECINFO.') }}</span>
    </p>
@else
    <span {{ $attributes->merge(['class' => 'inline-flex w-fit items-center gap-1 rounded-full bg-signal/15 px-2.5 py-0.5 text-[12px] font-semibold text-navy']) }}>
        <x-lucide name="flask-conical" class="size-3.5" />{{ __('Exemple fictif (démo)') }}
    </span>
@endif
