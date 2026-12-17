<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use App\Services\Audit;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    private array $roleNames = [];

    protected function getHeaderActions(): array
    {
        return [UserResource::deleteAction()];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return [...$data, 'role_names' => $this->record->roles->pluck('name')->all()];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->roleNames = $data['role_names'] ?? [];
        unset($data['role_names']);
        if ($this->record->is(auth()->user())) {
            $data['is_active'] = true; // on ne se désactive pas soi-même
        }
        if (! empty($data['is_staff'])) {
            $data['client_id'] = null;
        }
        if (array_key_exists('is_active', $data) && (bool) $data['is_active'] !== (bool) $this->record->is_active) {
            Audit::log($data['is_active'] ? 'user.activated' : 'user.deactivated', $this->record);
        }

        return $data;
    }

    protected function afterSave(): void
    {
        $roles = $this->record->is_staff ? $this->roleNames : [];
        if ($this->record->is(auth()->user())) {
            return; // ses propres rôles ne se modifient pas soi-même (ni élévation, ni rétrogradation accidentelle)
        }
        UserResource::syncRoles($this->record, $roles);
    }
}
