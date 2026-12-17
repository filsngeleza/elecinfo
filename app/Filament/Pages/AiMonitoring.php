<?php

namespace App\Filament\Pages;

use App\Ai\RequestClassifier;
use App\Ai\SiteAssistant;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;

/** Suivi de l'aide automatique (M19) : taux de correction de la qualification, questions sans réponse de l'assistant. */
class AiMonitoring extends Page
{
    protected string $view = 'filament.pages.ai-monitoring';

    protected static string|\UnitEnum|null $navigationGroup = 'Pilotage';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cpu-chip';

    protected static ?string $navigationLabel = 'Aide automatique';

    protected static ?string $title = 'Aide automatique : suivi';

    protected static ?string $slug = 'pilotage/aide-automatique';

    protected static ?int $navigationSort = 5;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('bi.view') ?? false;
    }

    public function getData(): array
    {
        $since = now()->subDays(30);
        $logs = DB::table('ai_assistant_logs')->where('created_at', '>=', $since);

        return [
            'classification' => app(RequestClassifier::class)->stats(),
            'assistant_enabled' => SiteAssistant::enabled(),
            'questions' => (clone $logs)->count(),
            'answered' => (clone $logs)->where('answered', true)->count(),
            'unanswered' => (clone $logs)->where('answered', false)->orderByDesc('created_at')->limit(30)->get(['question', 'locale', 'created_at']),
        ];
    }
}
