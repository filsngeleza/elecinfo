<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\CrmTaskResource;
use App\Filament\Resources\OpportunityResource;
use App\Filament\Resources\QuoteRequestResource;
use App\Filament\Resources\QuoteResource;
use App\Filament\Resources\TicketResource;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Tableau de bord : ce qui attend une action, selon les droits de la personne connectée. */
class WorkloadOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        $u = auth()->user();
        $stats = [];

        if ($u->can('quote_requests.view')) {
            $n = QuoteRequestResource::getEloquentQuery()->where('status', 'new')->count();
            $stats[] = Stat::make('Demandes de devis nouvelles', $n)->description('À qualifier')->color($n ? 'danger' : 'success')
                ->url(QuoteRequestResource::getUrl('index', ['filters' => ['status' => ['value' => 'new']]]));
        }
        if ($u->can('quotes.approve')) {
            $n = QuoteResource::getEloquentQuery()->where('status', 'pending_approval')->count();
            $stats[] = Stat::make('Devis à valider', $n)->color($n ? 'warning' : 'success')
                ->url(QuoteResource::getUrl('index', ['filters' => ['status' => ['value' => 'pending_approval']]]));
        }
        if ($u->can('quotes.view')) {
            $n = QuoteResource::getEloquentQuery()->where('status', 'sent')->count();
            $stats[] = Stat::make('Devis en attente de réponse', $n)->url(QuoteResource::getUrl('index', ['filters' => ['status' => ['value' => 'sent']]]));
        }
        if ($u->can('tickets.view')) {
            $open = TicketResource::getEloquentQuery()->whereNotIn('status', ['resolved', 'closed', 'cancelled']);
            $late = (clone $open)->where('due_at', '<', now())->count();
            $stats[] = Stat::make('Interventions ouvertes', (clone $open)->count())->description($late ? $late.' en retard sur le délai cible' : 'Aucune en retard')
                ->color($late ? 'danger' : 'success')->url(TicketResource::getUrl('index'));
        }
        if ($u->can('crm.view')) {
            $amount = OpportunityResource::getEloquentQuery()->whereNotIn('stage', ['won', 'lost'])->where('currency', 'USD')->selectRaw('sum(amount * probability / 100) as w')->value('w');
            $stats[] = Stat::make('Pipeline pondéré (USD)', money($amount ?? 0, 'USD', 'fr'))->description('Montant × probabilité, opportunités ouvertes')
                ->url(OpportunityResource::getUrl('index'));
            $n = CrmTaskResource::getEloquentQuery()->whereNull('done_at')->where('due_at', '<=', now()->endOfDay())->count();
            $stats[] = Stat::make('Relances du jour', $n)->color($n ? 'warning' : 'success')->url(CrmTaskResource::getUrl('index'));
        }

        return $stats;
    }
}
