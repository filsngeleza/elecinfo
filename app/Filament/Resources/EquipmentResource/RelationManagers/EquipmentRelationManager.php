<?php

namespace App\Filament\Resources\EquipmentResource\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Illuminate\Database\Eloquent\Model;

/** Onglet de la fiche équipement : modifiable avec gmao.manage. */
abstract class EquipmentRelationManager extends RelationManager
{
    public function isReadOnly(): bool
    {
        return ! auth()->user()->can('gmao.manage');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()->can('gmao.view');
    }
}
