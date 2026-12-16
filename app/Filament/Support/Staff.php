<?php

namespace App\Filament\Support;

use App\Models\User;

/** Listes du personnel actif, par permission, pour les champs d'affectation. */
class Staff
{
    public static function with(string $permission): array
    {
        return User::query()->where('is_staff', true)->where('is_active', true)->permission($permission)->orderBy('name')->pluck('name', 'id')->all();
    }

    public static function technicians(): array
    {
        return User::query()->where('is_staff', true)->where('is_active', true)->role(['technicien', 'responsable_technique', 'chef_projet'])->orderBy('name')->pluck('name', 'id')->all();
    }
}
