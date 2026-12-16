<?php

namespace App\Filament\Pages;

use App\Services\SiteHealth;
use Filament\Pages\Page;

/** Santé technique du site : contrôles en direct, dernières erreurs du journal et outils de suivi externes. */
class SiteHealthPage extends Page
{
    protected string $view = 'filament.pages.site-health';

    protected static string|\UnitEnum|null $navigationGroup = 'Suivi du site';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-heart';

    protected static ?string $navigationLabel = 'Santé du site';

    protected static ?string $title = 'Santé du site';

    protected static ?string $slug = 'sante-du-site';

    protected static ?int $navigationSort = 2;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('health.view') ?? false;
    }

    public function getReport(): array
    {
        $health = app(SiteHealth::class);
        $checks = $health->checks();

        return [
            'overall' => $health->overall($checks),
            'checks' => $checks,
            'errors' => $health->errorEntries(hours: 168, limit: 30),
            'release' => config('app.release'),
            'deployed_at' => config('app.deployed_at'),
        ];
    }
}
