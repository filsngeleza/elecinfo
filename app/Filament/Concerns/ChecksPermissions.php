<?php

namespace App\Filament\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * Contrôle d'accès des ressources du back-office par permission (RBAC, ENF-SEC-04).
 * Chaque ressource déclare $viewPermission et $managePermission.
 */
trait ChecksPermissions
{
    protected static function allowed(?string $permission): bool
    {
        $user = auth()->user();
        return $permission !== null && $user !== null && $user->can($permission);
    }

    public static function canViewAny(): bool
    {
        return static::allowed(static::$viewPermission ?? static::$managePermission ?? null);
    }

    public static function canView(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canCreate(): bool
    {
        return static::allowed(static::$managePermission ?? null);
    }

    public static function canEdit(Model $record): bool
    {
        return static::allowed(static::$managePermission ?? null);
    }

    public static function canDelete(Model $record): bool
    {
        return static::allowed(static::$deletePermission ?? static::$managePermission ?? null);
    }

    public static function canDeleteAny(): bool
    {
        return static::allowed(static::$deletePermission ?? static::$managePermission ?? null);
    }
}
