<x-filament-panels::page>
    @php $results = $this->results(); @endphp
    <form wire:submit.prevent="$refresh" style="display:flex;gap:.5rem">
        <input type="search" wire:model="q" placeholder="Ex. : schéma du tableau électrique de l'hôtel, fiche technique onduleur 5 kVA…" maxlength="200"
            style="flex:1;border:1px solid rgba(127,127,127,.35);border-radius:8px;padding:.5rem .75rem;background:transparent">
        <x-filament::button type="submit" icon="heroicon-o-magnifying-glass">Rechercher</x-filament::button>
    </form>
    <p style="font-size:.8rem;opacity:.7">Recherche par mots-clés dans le titre, les étiquettes, la description, le dossier et le nom du fichier (le contenu des fichiers n'est pas lu). Seuls les documents auxquels vous avez accès apparaissent.</p>

    @if (mb_strlen(trim($q)) >= 3)
        @forelse ($results as $r)
            @php $doc = $r['document']; @endphp
            <div style="border:1px solid rgba(127,127,127,.2);border-radius:10px;padding:.75rem 1rem">
                <a href="{{ \App\Filament\Resources\DocumentResource::getUrl('view', ['record' => $doc]) }}" style="font-weight:600">{{ $doc->title }}</a>
                <div style="font-size:.8rem;opacity:.75">Source : {{ \App\Models\Document::CATEGORIES[$doc->category] ?? $doc->category }}@if ($doc->folder) · dossier {{ $doc->folder->name }}@endif @if ($doc->latestVersion) · {{ $doc->latestVersion->original_name }} (v{{ $doc->current_version }})@endif</div>
                @if ($doc->description)<p style="font-size:.85rem;margin-top:.25rem">{{ \Illuminate\Support\Str::limit($doc->description, 200) }}</p>@endif
                <div style="font-size:.75rem;opacity:.7;margin-top:.25rem">Mots retrouvés : {{ implode(', ', $r['matched']) }}</div>
            </div>
        @empty
            <p>Aucun document ne correspond. Essayez d'autres mots ou demandez au responsable documentaire.</p>
        @endforelse
    @endif
</x-filament-panels::page>
