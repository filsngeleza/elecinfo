<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Messages du formulaire de contact mis de côté par le filtre anti-spam, en attente de vérification par l'équipe. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blocked_messages', function (Blueprint $table) {
            $table->id();
            $table->string('subject', 30);
            $table->string('name', 120);
            $table->string('company', 160)->nullable();
            $table->string('email', 160)->nullable();
            $table->string('phone', 30)->nullable();
            $table->text('message');
            $table->string('locale', 5)->default('fr');
            $table->json('reasons');
            $table->string('ip', 45)->nullable();
            $table->timestamps();
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blocked_messages');
    }
};
