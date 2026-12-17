<?php

use App\Support\SeoDefaults;
use Illuminate\Database\Migrations\Migration;

/** Remplit les titres et descriptions SEO encore vides des pages et des services (voir App\Support\SeoDefaults). */
return new class extends Migration
{
    public function up(): void
    {
        SeoDefaults::fillEmpty();
    }

    public function down(): void
    {
        // Rien à annuler : les textes restent modifiables dans l'administration.
    }
};
