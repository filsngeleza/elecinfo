<?php

namespace App\Filament\Resources\SiteTextResource\Pages;

use App\Filament\Resources\SiteTextResource;
use App\Models\SiteText;
use App\Support\SiteTexts;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListSiteTexts extends ListRecords
{
    protected static string $resource = SiteTextResource::class;

    public function mount(): void
    {
        parent::mount();
        if (SiteText::query()->doesntExist()) {
            SiteTexts::sync();   // premier passage : recense les textes des pages
        }
    }

    public function getSubheading(): ?string
    {
        return 'Tous les textes fixes des pages publiques (titres, boutons, paragraphes, menu, pied de page), en français et en anglais. Les contenus (services, réalisations, actualités, FAQ, pages) se modifient dans leurs propres rubriques.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sync')->label('Actualiser la liste')->icon('heroicon-o-arrow-path')->color('gray')
                ->action(function () {
                    $r = SiteTexts::sync();
                    Notification::make()->title("{$r['total']} textes recensés, {$r['added']} nouveaux")->success()->send();
                }),
        ];
    }
}
