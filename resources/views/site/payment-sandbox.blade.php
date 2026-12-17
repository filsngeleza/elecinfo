@extends('layouts.site', ['title' => __('Simulateur de paiement'), 'noindex' => true])

{{-- Simulateur de prestataire (développement et tests uniquement, jamais en production). --}}
@section('content')
    <section class="wrap py-16">
        <div class="mx-auto max-w-lg card p-8">
            <p class="badge-pending">{{ __('SIMULATION — aucun argent réel') }}</p>
            <h1 class="mt-4 text-2xl font-bold">{{ __('Prestataire de paiement (bac à sable)') }}</h1>
            <p class="mt-3 text-[15px] text-steel">{{ __('Facture') }} {{ $p->invoice->number }} · {{ money($p->amount, $p->currency) }} · {{ __(\App\Models\OnlinePayment::METHODS[$p->method]) }}@if ($p->operator) · {{ config('payments.mobile_operators')[$p->operator] ?? $p->operator }} {{ $p->maskedPhone() }}@endif</p>
            <form method="post" action="{{ route('payments.sandbox.complete', ['payment' => $p->uuid]) }}" class="mt-6 flex gap-3">
                @csrf
                <button name="outcome" value="success" class="btn-primary flex-1">{{ __('Simuler un paiement réussi') }}</button>
                <button name="outcome" value="failure" class="btn-secondary flex-1">{{ __('Simuler un échec') }}</button>
            </form>
        </div>
    </section>
@endsection
