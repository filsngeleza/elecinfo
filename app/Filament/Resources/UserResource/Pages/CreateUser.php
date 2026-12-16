<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use App\Services\Audit;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    private array $roleNames = [];

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->roleNames = $data['role_names'] ?? [];
        unset($data['role_names']);
        if (! empty($data['is_staff'])) {
            $data['client_id'] = null;
        }

        // Mot de passe aléatoire inutilisable : l'utilisateur définit le sien via le lien envoyé.
        return [...$data, 'password' => Str::password(40)];
    }

    protected function afterCreate(): void
    {
        $this->record->forceFill(['email_verified_at' => now()])->save();
        UserResource::syncRoles($this->record, $this->record->is_staff ? $this->roleNames : []);
        Audit::log('user.created', $this->record);
        Password::broker()->sendResetLink(['email' => $this->record->email]);
    }
}
