@extends('portal.layout', ['title' => __('Mes commandes')])
@section('portal')
    <h1 class="h-section">{{ __('Mes commandes') }}</h1>
    @if ($pending)<p class="mt-4 rounded-md bg-signal/15 p-4 text-[15px]">{{ trans_choice(':count commande attend votre validation.|:count commandes attendent votre validation.', $pending, ['count' => $pending]) }}</p>@endif
    @if ($orders->isEmpty())
        <div class="mt-8">@include('site.partials.empty', ['icon' => 'shopping-cart', 'title' => __('Aucune commande pour le moment'), 'action' => '<a class="btn-primary" href="'.lroute('shop.index').'">'.e(__('Voir la boutique')).'</a>'])</div>
    @else
        <div class="mt-8 overflow-x-auto">
            <table class="w-full text-left text-[15px]">
                <thead class="text-sm text-steel"><tr><th class="py-2">{{ __('Commande') }}</th><th>{{ __('Date') }}</th><th>{{ __('Statut') }}</th><th class="text-right">{{ __('Total') }}</th></tr></thead>
                <tbody class="divide-y divide-line border-y border-line">
                    @foreach ($orders as $o)
                        <tr><td class="py-3"><a href="{{ lroute('portal.orders.show', $o) }}" class="font-semibold">{{ $o->number }}</a></td><td>{{ $o->created_at->timezone(config('elecinfo.timezone'))->format('d/m/Y') }}</td><td>{{ $o->statusLabel() }}</td><td class="text-right">{{ money((float) $o->total, $o->currency) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-6">{{ $orders->links() }}</div>
    @endif
@endsection
