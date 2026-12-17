@extends('portal.layout', ['title' => $t->reference])
@section('portal')
    <a href="{{ lroute('portal.dashboard') }}" class="text-sm no-underline">← {{ __('Tableau de bord') }}</a>
    <div class="mt-4 flex flex-wrap items-center gap-3"><h1 class="h-section">{{ __('Intervention :ref', ['ref' => $t->reference]) }}</h1>@include('portal.status', ['s' => $t->status, 'ticket' => true])</div>
    <p class="mt-2 text-steel">{{ domain_label($t->domain) }} · {{ $t->commune }}</p>
    <div class="mt-8 grid gap-8 lg:grid-cols-3">
        <div class="lg:col-span-2">
            <h2 class="text-lg font-bold">{{ __('Description') }}</h2>
            <p class="mt-2 whitespace-pre-line text-[15px]">{{ $t->description }}</p>
            @if ($t->resolution)<h2 class="mt-8 text-lg font-bold">{{ __('Compte rendu') }}</h2><p class="mt-2 whitespace-pre-line text-[15px]">{{ $t->resolution }}</p>@endif
            <h2 class="mt-8 text-lg font-bold">{{ __('Historique') }}</h2>
            <ol class="mt-4 space-y-4 border-l-2 border-energy/30 pl-5">
                @foreach ($t->events as $e)
                    <li class="relative"><span class="absolute top-1.5 -left-[27px] size-3 rounded-full bg-energy"></span><p class="text-sm text-steel">{{ $e->created_at->timezone(config('elecinfo.timezone'))->format('d/m/Y H:i') }}</p>@if ($e->to_status)<p class="font-semibold">@include('portal.status', ['s' => $e->to_status, 'ticket' => true])</p>@endif @if ($e->note)<p class="text-[15px]">{{ $e->note }}</p>@endif</li>
                @endforeach
            </ol>
        </div>
        <aside class="space-y-4">
            <div class="card p-5"><p class="text-sm text-steel">{{ __('Rendez-vous') }}</p><p class="mt-1 font-semibold">{{ $t->scheduled_at ? $t->scheduled_at->timezone(config('elecinfo.timezone'))->translatedFormat('l j F Y, H:i') : __('À planifier') }}</p>@if ($t->technicians->isNotEmpty())<p class="mt-3 text-sm text-steel">{{ __('Technicien(s)') }}</p><p class="font-semibold">{{ $t->technicians->pluck('name')->implode(', ') }}</p>@endif</div>
            @if ($t->satisfaction_rating)
                <div class="card p-5"><p class="text-sm text-steel">{{ __('Votre évaluation') }}</p><p class="mt-1 font-semibold">{{ $t->satisfaction_rating }} / 5</p>@if ($t->satisfaction_comment)<p class="mt-2 text-sm whitespace-pre-line">{{ $t->satisfaction_comment }}</p>@endif</div>
            @elseif ($t->canBeRated())
                <form method="post" action="{{ lroute('portal.ticket.rate', $t->id) }}" class="card space-y-3 p-5">
                    @csrf
                    <p class="font-semibold">{{ __('Évaluer cette intervention') }}</p>
                    <div><label class="field-label" for="rating">{{ __('Note') }}</label><select id="rating" name="rating" class="input" required>@for ($n = 5; $n >= 1; $n--)<option value="{{ $n }}">{{ $n }} / 5</option>@endfor</select></div>
                    <div><label class="field-label" for="comment">{{ __('Commentaire (facultatif)') }}</label><textarea id="comment" name="comment" rows="3" maxlength="1000" class="input"></textarea></div>
                    @error('rating')<p class="text-sm text-red-700">{{ $message }}</p>@enderror
                    <button class="btn-primary" type="submit">{{ __('Envoyer mon évaluation') }}</button>
                </form>
            @endif
            @if ($t->attachments->isNotEmpty())<div class="card p-5"><p class="font-semibold">{{ __('Fichiers') }}</p><ul class="mt-2 space-y-1 text-sm">@foreach ($t->attachments as $a)<li><a href="{{ route('attachments.show', $a) }}">{{ $a->original_name }}</a></li>@endforeach</ul></div>@endif
        </aside>
    </div>
@endsection
