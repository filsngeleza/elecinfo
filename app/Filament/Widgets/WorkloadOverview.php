<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\CrmTaskResource;
use App\Filament\Resources\OpportunityResource;
use App\Filament\Resources\PaymentResource;
use App\Filament\Resources\PostResource;
use App\Filament\Resources\QuoteRequestResource;
use App\Filament\Resources\QuoteResource;
use App\Filament\Resources\TestimonialResource;
use App\Filament\Resources\TicketResource;
use App\Models\Payment;
use App\Models\Testimonial;
use App\Services\PaymentService;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Tableau de bord : ce qui attend une action, selon les droits de la personne connectée. */
class WorkloadOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected ?string $pollingInterval = null;

    protected ?string $heading = 'À traiter';

    protected ?string $description = 'Ce qui attend une action de votre part ou de votre équipe.';

    protected int|array|null $columns = ['md' => 3, 'xl' => 4];

    protected function getStats(): array
    {
        $u = auth()->user();
        $stats = [];

        if ($u->can('quote_requests.view')) {
            $n = QuoteRequestResource::getEloquentQuery()->where('status', 'new')->count();
            $stats[] = Stat::make('Demandes de devis nouvelles', $n)->description('À qualifier')->descriptionIcon('heroicon-m-inbox-arrow-down')->color($n ? 'danger' : 'success')
                ->url(QuoteRequestResource::getUrl('index', ['filters' => ['status' => ['value' => 'new']]]));
        }
        if ($u->can('quotes.approve')) {
            $n = QuoteResource::getEloquentQuery()->where('status', 'pending_approval')->count();
            $stats[] = Stat::make('Devis à valider', $n)->description('Validation avant envoi')->descriptionIcon('heroicon-m-check-badge')->color($n ? 'warning' : 'success')
                ->url(QuoteResource::getUrl('index', ['filters' => ['status' => ['value' => 'pending_approval']]]));
        }
        if ($u->can('quotes.view')) {
            $n = QuoteResource::getEloquentQuery()->where('status', 'sent')->count();
            $stats[] = Stat::make('Devis en attente de réponse', $n)->description('Envoyés au client')->descriptionIcon('heroicon-m-paper-airplane')->url(QuoteResource::getUrl('index', ['filters' => ['status' => ['value' => 'sent']]]));
        }
        if ($u->can('tickets.view')) {
            $open = TicketResource::getEloquentQuery()->whereNotIn('status', ['resolved', 'closed', 'cancelled']);
            $late = (clone $open)->where('due_at', '<', now())->count();
            $stats[] = Stat::make('Interventions ouvertes', (clone $open)->count())->description($late ? $late.' en retard sur le délai cible' : 'Aucune en retard')->descriptionIcon($late ? 'heroicon-m-exclamation-triangle' : 'heroicon-m-check-circle')
                ->color($late ? 'danger' : 'success')->url(TicketResource::getUrl('index'));
        }
        if ($u->can('crm.view')) {
            $amount = OpportunityResource::getEloquentQuery()->whereNotIn('stage', ['won', 'lost'])->where('currency', 'USD')->selectRaw('sum(amount * probability / 100) as w')->value('w');
            $stats[] = Stat::make('Pipeline pondéré (USD)', money($amount ?? 0, 'USD', 'fr'))->description('Montant × probabilité, opportunités ouvertes')->descriptionIcon('heroicon-m-funnel')
                ->url(OpportunityResource::getUrl('index'));
            $n = CrmTaskResource::getEloquentQuery()->whereNull('done_at')->where('due_at', '<=', now()->endOfDay())->count();
            $stats[] = Stat::make('Relances du jour', $n)->description('Tâches CRM échues ou du jour')->descriptionIcon('heroicon-m-bell-alert')->color($n ? 'warning' : 'success')->url(CrmTaskResource::getUrl('index'));
        }

        if ($u->can('finance.view')) {
            $n = Payment::query()->where('status', '!=', 'matched')->count();
            $stats[] = Stat::make('Encaissements à rapprocher', $n)->description('Paiements reçus sans facture associée')->descriptionIcon('heroicon-m-link')
                ->color($n ? 'danger' : 'success')->url(PaymentResource::getUrl('index', ['filters' => ['queue' => ['isActive' => true]]]));
            $today = now(config('elecinfo.timezone'));
            $rate = app(PaymentService::class)->autoMatchRate($today->copy()->subDays(29)->toDateString(), $today->toDateString());
            $stats[] = Stat::make('Rapprochement automatique (30 j)', $rate['rate'] === null ? '—' : num($rate['rate'], 1, 'fr').' %')
                ->description($rate['automatic'].' sur '.$rate['total'].' encaissement(s) rapprochés sans saisie')->descriptionIcon('heroicon-m-bolt');
        }
        if ($u->can('testimonials.approve')) {
            $n = Testimonial::query()->whereNull('approved_at')->count();
            $stats[] = Stat::make('Témoignages à approuver', $n)->description('Avant publication sur le site')
                ->descriptionIcon('heroicon-m-chat-bubble-left-right')->color($n ? 'warning' : 'success')->url(TestimonialResource::canViewAny() ? TestimonialResource::getUrl('index') : null);
        }
        if ($u->can('cms.manage')) {
            $drafts = PostResource::getEloquentQuery()->where('status', 'draft')->count();
            $scheduled = PostResource::getEloquentQuery()->where('status', 'published')->where('publish_at', '>', now())->count();
            $stats[] = Stat::make('Articles en brouillon', $drafts)->description($scheduled ? $scheduled.' publication(s) programmée(s)' : 'Aucune publication programmée')
                ->descriptionIcon('heroicon-m-newspaper')->url(PostResource::getUrl('index'));
        }

        return $stats;
    }
}
