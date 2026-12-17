@extends('layouts.site', ['title' => __('Paiement'), 'noindex' => true])

@section('content')
    <section class="wrap py-20">
        <div class="mx-auto max-w-2xl text-center">
            @if ($p->status === 'succeeded' || $p->status === 'partially_refunded' || $p->status === 'refunded')
                <span class="mx-auto flex size-16 items-center justify-center rounded-full bg-deep/10 text-deep"><x-lucide name="circle-check" class="size-9" /></span>
                <h1 class="mt-6 h-section">{{ __('Paiement reçu') }}</h1>
                <p class="lead mt-4">{{ __(':amount reçus pour la facture :num. Merci.', ['amount' => money($p->amount, $p->currency), 'num' => $p->invoice->number]) }}</p>
            @elseif ($p->status === 'failed')
                <span class="mx-auto flex size-16 items-center justify-center rounded-full bg-danger/10 text-danger"><x-lucide name="x" class="size-9" /></span>
                <h1 class="mt-6 h-section">{{ __('Le paiement n\'a pas abouti') }}</h1>
                <p class="lead mt-4">{{ __('Aucun montant n\'a été débité. Vous pouvez réessayer depuis le lien reçu, ou nous contacter.') }}</p>
            @else
                <span class="mx-auto flex size-16 items-center justify-center rounded-full bg-signal/15 text-[#8A5A00]"><x-lucide name="clock" class="size-9" /></span>
                <h1 class="mt-6 h-section">{{ __('Paiement en attente de confirmation') }}</h1>
                <p class="lead mt-4">{{ $p->method === 'mobile_money' ? __('Confirmez le paiement sur votre téléphone, puis actualisez cette page.') : __('Nous attendons la confirmation du prestataire. Actualisez cette page dans un instant.') }}</p>
                <a href="{{ request()->url() }}" class="btn-secondary mt-6">{{ __('Actualiser') }}</a>
            @endif
            <p class="mt-8 text-[13px] text-steel">{{ __('Référence de la transaction') }} : {{ $p->provider_reference }}</p>
        </div>
    </section>
@endsection
