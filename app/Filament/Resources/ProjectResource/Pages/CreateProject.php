<?php

namespace App\Filament\Resources\ProjectResource\Pages;

use App\Filament\Resources\ProjectResource;
use App\Models\Quote;
use App\Services\ProjectService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

/** Création via ProjectService : code PRJ-AAAA-NNN, phases standard du type, journal. */
class CreateProject extends CreateRecord
{
    protected static string $resource = ProjectResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        if (! empty($data['quote_id']) && ($quote = Quote::query()->find($data['quote_id']))) {
            $project = app(ProjectService::class)->createFromQuote($quote, $data['type'], auth()->user());
            $project->update(collect($data)->except(['quote_id', 'type', 'client_id', 'currency', 'contract_amount'])->filter(fn ($v) => $v !== null)->all());

            return $project;
        }

        return app(ProjectService::class)->create($data, auth()->user());
    }

    protected function getRedirectUrl(): string
    {
        return ProjectResource::getUrl('view', ['record' => $this->record]);
    }
}
