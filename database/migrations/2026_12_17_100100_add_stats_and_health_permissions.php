<?php

use App\Support\Rbac;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Nouvelles permissions « statistiques » et « santé du site », ajoutées aux rôles prévus par la matrice
 * sans retirer les droits modifiés dans le back-office (le seeder complet ne tourne qu'à la première installation).
 */
return new class extends Migration
{
    private const NEW = ['stats.view', 'health.view'];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (self::NEW as $p) {
            Permission::findOrCreate($p, 'web');
        }
        foreach (Rbac::matrix() as $roleName => $perms) {
            $grant = array_values(array_intersect(self::NEW, $perms));
            $role = Role::query()->where('name', $roleName)->where('guard_name', 'web')->first();
            if ($grant && $role) {
                $role->givePermissionTo($grant);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::query()->whereIn('name', self::NEW)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
