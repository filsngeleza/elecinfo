<?php

namespace App\Filament\Resources\TicketResource\Pages;

use App\Filament\Resources\TicketResource;
use App\Models\Ticket;
use Filament\Resources\Pages\EditRecord;

class EditTicket extends EditRecord
{
    protected static string $resource = TicketResource::class;

    protected function getHeaderActions(): array
    {
        return static::getResource()::editHeaderActions();
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // Une priorité modifiée recalcule le délai cible depuis la création.
        if (($data['priority'] ?? null) !== $this->record->priority) {
            $data['due_at'] = $this->record->created_at->copy()->addHours(Ticket::TARGET_HOURS[$data['priority']] ?? 72);
        }

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return TicketResource::getUrl('view', ['record' => $this->record]);
    }
}
