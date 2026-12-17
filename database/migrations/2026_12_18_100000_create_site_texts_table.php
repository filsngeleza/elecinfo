<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Textes visibles du site public (clés __() des vues), modifiables depuis l'administration.
        Schema::create('site_texts', function (Blueprint $table) {
            $table->id();
            $table->char('key_hash', 40)->unique();   // sha1 de la clé : les clés peuvent dépasser la longueur d'un index MySQL
            $table->text('key');                       // texte d'origine en français (clé de traduction)
            $table->string('page', 120)->index();      // page ou zone du site où le texte apparaît
            $table->text('fr')->nullable();            // texte français modifié (vide = texte d'origine)
            $table->text('en')->nullable();            // texte anglais modifié (vide = traduction d'origine)
            $table->boolean('in_use')->default(true); // faux si le texte n'apparaît plus dans les vues
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_texts');
    }
};
