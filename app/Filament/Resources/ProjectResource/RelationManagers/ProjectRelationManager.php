<?php

namespace App\Filament\Resources\ProjectResource\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Illuminate\Database\Eloquent\Model;

/** Onglet de la fiche projet : lecture seule si le projet est clos ou sans la permission requise. */
abstract class ProjectRelationManager extends RelationManager
{
    protected static string $permission = 'projects.manage';

    public function isReadOnly(): bool
    {
        return $this->getOwnerRecord()->isClosed() || ! auth()->user()->can(static::$permission);
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()->can('projects.view');
    }
}
