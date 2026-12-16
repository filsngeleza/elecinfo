<?php

namespace Tests\Concerns;

use App\Models\Client;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

trait CreatesStaff
{
    protected function seedRoles(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    protected function staff(string $role, array $attrs = []): User
    {
        $u = User::factory()->create(['is_staff' => true, 'is_active' => true, ...$attrs]);
        $u->assignRole($role);

        return $u;
    }

    protected function client(array $attrs = []): Client
    {
        return Client::query()->create(['name' => 'Client de test', 'email' => 'client'.uniqid().'@example.test', 'phone' => '+243810000000', ...$attrs]);
    }
}
