<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marqueur des contenus de démonstration (commande « elecinfo:demo »).
 * Les lignes is_demo = true sont affichées avec un badge « Exemple fictif » et retirées d'un coup.
 */
return new class extends Migration
{
    private const TABLES = ['case_studies', 'products', 'posts', 'price_items'];

    public function up(): void
    {
        foreach (self::TABLES as $t) {
            Schema::table($t, function (Blueprint $table) {
                $table->boolean('is_demo')->default(false)->index();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $t) {
            Schema::table($t, function (Blueprint $table) use ($t) {
                $table->dropIndex($t.'_is_demo_index');
                $table->dropColumn('is_demo');
            });
        }
    }
};
