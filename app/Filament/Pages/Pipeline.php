<?php

namespace App\Filament\Pages;

use App\Filament\Resources\OpportunityResource;
use App\Models\Opportunity;
use App\Services\Audit;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;

/** Pipeline commercial en colonnes : une colonne par étape, déplacement d'une carte par simple sélection. */
class Pipeline extends Page
{
    protected string $view = 'filament.pages.pipeline';

    protected static string|\UnitEnum|null $navigationGroup = 'Ventes et clients';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-view-columns';

    protected static ?string $navigationLabel = 'Pipeline';

    protected static ?string $title = 'Pipeline commercial';

    protected static ?int $navigationSort = 4;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('crm.view') ?? false;
    }

    public function getColumns(): Collection
    {
        $items = OpportunityResource::getEloquentQuery()->with('owner')->orderBy('position')->latest('updated_at')->get()->groupBy('stage');

        return collect(Opportunity::STAGES)->map(fn ($label, $stage) => [
            'stage' => $stage,
            'label' => $label,
            'items' => $items->get($stage, collect()),
            'total' => $items->get($stage, collect())->where('currency', 'USD')->sum('amount'),
        ]);
    }

    public function move(int $id, string $stage): void
    {
        abort_unless(auth()->user()->can('crm.manage') && array_key_exists($stage, Opportunity::STAGES), 403);
        $opp = OpportunityResource::getEloquentQuery()->findOrFail($id);
        if ($stage === 'lost') {
            Notification::make()->title('Ouvrez l\'opportunité pour indiquer le motif de perte.')->warning()->send();

            return;
        }
        $from = $opp->stage;
        $opp->update(['stage' => $stage, 'probability' => Opportunity::STAGE_PROBABILITY[$stage]]);
        Audit::log('opportunity.stage', $opp, ['from' => $from, 'to' => $stage]);
        Notification::make()->title('« '.$opp->title.' » → '.Opportunity::STAGES[$stage])->success()->send();
    }
}
