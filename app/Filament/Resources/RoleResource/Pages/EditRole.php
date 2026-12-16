<?php

namespace App\Filament\Resources\RoleResource\Pages;

use App\Filament\Resources\RoleResource;
use App\Services\Audit;
use Filament\Resources\Pages\EditRecord;
use Spatie\Permission\PermissionRegistrar;

class EditRole extends EditRecord
{
    protected static string $resource = RoleResource::class;

    private array $before = [];

    protected function beforeSave(): void
    {
        $this->before = $this->record->permissions->pluck('name')->sort()->values()->all();
    }

    protected function afterSave(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $after = $this->record->fresh()->permissions->pluck('name')->sort()->values()->all();
        Audit::log('role.permissions', $this->record, ['added' => array_values(array_diff($after, $this->before)), 'removed' => array_values(array_diff($this->before, $after))]);
    }
}
