<?php

namespace App\Filament\Pages;

use App\Services\Audit;
use App\Services\SiteHealth;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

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

    protected function getHeaderActions(): array
    {
        return [
            // Relance tous les contrôles : la page est recalculée à chaque action Livewire.
            Action::make('refresh')
                ->label('Actualiser')
                ->icon('heroicon-o-arrow-path')
                ->color('primary')
                ->action(fn () => Notification::make()->success()
                    ->title('Contrôles relancés à '.now()->timezone(config('elecinfo.timezone'))->format('H:i:s'))->send()),
            Action::make('testMail')
                ->label('Envoyer un e-mail de test')
                ->icon('heroicon-o-paper-airplane')
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading('Envoyer un e-mail de test')
                ->modalDescription(fn () => 'Un e-mail de test va être envoyé à '.auth()->user()->email.' avec la configuration du site.')
                ->modalSubmitActionLabel('Envoyer')
                ->action(fn () => $this->sendTestMail()),
            Action::make('acknowledgeErrors')
                ->label('Marquer les erreurs comme résolues')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->visible(fn () => $this->unresolvedErrors() > 0)
                ->requiresConfirmation()
                ->modalHeading('Marquer les erreurs comme résolues')
                ->modalDescription('Les erreurs déjà enregistrées ne compteront plus dans le contrôle « Erreurs des dernières 24 h ». Elles restent visibles dans la liste. Toute nouvelle erreur fera de nouveau passer le contrôle en orange ou en rouge.')
                ->modalSubmitActionLabel('Marquer comme résolues')
                ->action(function () {
                    $n = $this->unresolvedErrors();
                    $at = app(SiteHealth::class)->acknowledgeErrors();
                    Audit::log('health.errors_acknowledged', null, ['count' => $n, 'until' => $at->toIso8601String()]);
                    Notification::make()->success()->title($n.' erreur(s) marquée(s) comme résolue(s)')->send();
                }),
        ];
    }

    public function sendTestMail(): bool
    {
        $to = (string) auth()->user()->email;
        try {
            Mail::raw("Ceci est un e-mail de test envoyé depuis la page « Santé du site » du back-office ELECINFO.\n\nS'il vous parvient, l'envoi des e-mails du site fonctionne.", function ($m) use ($to) {
                $m->to($to)->subject('ELECINFO : e-mail de test');
            });
        } catch (\Throwable $e) {
            Notification::make()->danger()->title('L\'e-mail n\'est pas parti')->body(Str::limit($e->getMessage(), 300))->persistent()->send();

            return false;
        }
        Notification::make()->success()->title('E-mail de test envoyé à '.$to)->body('Vérifiez la boîte de réception (et les indésirables).')->send();

        return true;
    }

    private function unresolvedErrors(): int
    {
        return count(array_filter(app(SiteHealth::class)->errorEntries(hours: 24, limit: 500), fn ($e) => ! $e['resolved']));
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
