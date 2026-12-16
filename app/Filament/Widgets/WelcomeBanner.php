<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\SiteHealthPage;
use App\Filament\Pages\SiteStatistics;
use App\Filament\Resources\PostResource;
use App\Filament\Resources\QuoteRequestResource;
use App\Filament\Resources\QuoteResource;
use App\Filament\Resources\TicketResource;
use App\Services\DashboardMetrics;
use Filament\Widgets\Widget;

/** En-tête du tableau de bord : salutation, date de Kinshasa et raccourcis selon les droits. */
class WelcomeBanner extends Widget
{
    protected static ?int $sort = -10;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.welcome-banner';

    protected function getViewData(): array
    {
        $now = DashboardMetrics::now();
        $user = auth()->user();
        $days = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
        $months = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

        $actions = array_values(array_filter([
            QuoteRequestResource::canCreate() ? ['label' => 'Nouvelle demande', 'icon' => 'heroicon-m-inbox-arrow-down', 'url' => QuoteRequestResource::getUrl('create')] : null,
            QuoteResource::canCreate() ? ['label' => 'Nouveau devis', 'icon' => 'heroicon-m-document-text', 'url' => QuoteResource::getUrl('create')] : null,
            TicketResource::canCreate() ? ['label' => 'Nouvelle intervention', 'icon' => 'heroicon-m-wrench-screwdriver', 'url' => TicketResource::getUrl('create')] : null,
            PostResource::canCreate() ? ['label' => 'Nouvel article', 'icon' => 'heroicon-m-pencil-square', 'url' => PostResource::getUrl('create')] : null,
            SiteStatistics::canAccess() ? ['label' => 'Statistiques', 'icon' => 'heroicon-m-chart-bar', 'url' => SiteStatistics::getUrl()] : null,
            SiteHealthPage::canAccess() ? ['label' => 'Santé du site', 'icon' => 'heroicon-m-heart', 'url' => SiteHealthPage::getUrl()] : null,
        ]));

        return [
            'greeting' => $now->hour < 12 ? 'Bonjour' : ($now->hour < 18 ? 'Bon après-midi' : 'Bonsoir'),
            'name' => str($user->name)->before(' ')->toString() ?: $user->name,
            'date' => ucfirst($days[$now->dayOfWeek]).' '.$now->day.' '.$months[$now->month - 1].' '.$now->year.', '.$now->format('H:i').' (Kinshasa)',
            'role' => $user->roles->pluck('name')->map(fn ($r) => str($r)->replace('_', ' ')->ucfirst())->implode(', '),
            'actions' => $actions,
            'siteUrl' => url('/'),
        ];
    }
}
