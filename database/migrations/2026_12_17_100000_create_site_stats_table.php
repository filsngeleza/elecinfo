<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Statistiques de visite agrégées par jour, sans cookie ni donnée personnelle :
 * ni adresse IP, ni identifiant, ni empreinte du navigateur. Une ligne par jour et par valeur
 * de chaque dimension (page, source, appareil, langue).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_stats', function (Blueprint $table) {
            $table->id();
            $table->date('day');
            $table->string('dimension', 16);   // page | source | device | locale
            $table->string('value', 191);
            $table->unsignedInteger('views')->default(0);   // pages vues
            $table->unsignedInteger('entries')->default(0); // visites : arrivées depuis l'extérieur ou en accès direct
            $table->unique(['day', 'dimension', 'value']);
            $table->index(['dimension', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_stats');
    }
};
