<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Données de démarrage. Le premier compte super administrateur est créé à partir des variables
     * d'environnement ADMIN_EMAIL et ADMIN_PASSWORD (jamais de mot de passe dans le code).
     * Les données de démonstration ne sont chargées que hors production (DemoSeeder).
     */
    public function run(): void
    {
        $this->call([RolesAndPermissionsSeeder::class, ContentSeeder::class]);

        $email = env('ADMIN_EMAIL');
        $password = env('ADMIN_PASSWORD');
        if ($email && $password) {
            $admin = User::query()->firstOrCreate(['email' => $email], [
                'name' => env('ADMIN_NAME', 'Administrateur ELECINFO'),
                'password' => $password,
                'is_staff' => true,
                'email_verified_at' => now(),
            ]);
            $admin->assignRole('super_admin');
        } else {
            $this->command?->warn('ADMIN_EMAIL / ADMIN_PASSWORD non définis : aucun compte administrateur créé.');
        }

        if (! app()->isProduction() && env('SEED_DEMO', false)) {
            $this->call(DemoSeeder::class);
        }
    }
}
